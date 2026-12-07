<?php

declare(strict_types=1);

use App\Actions\Payroll\ApprovePayrollRunAction;
use App\Actions\Payroll\GeneratePayrollRunAction;
use App\Actions\Payroll\RetryPayrollRunAction;
use App\Actions\Payroll\SubmitPayrollRunForApprovalAction;
use App\Actions\Payroll\UpdatePayPeriodDatesAction;
use App\Models\Pas\AuditLog;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Models\User;
use App\Policies\Pas\PayrollRunPolicy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    useLmsSqliteMirror();
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->id();
        $table->string('full_name');
    });
    $this->approver = User::factory()->create(['school_id' => School::current()->id]);
    $this->approver->assignRole('payroll-approver');
    $this->maker = User::factory()->create(['school_id' => School::current()->id]);
    $this->maker->assignRole('payroll-officer');
});

it('lets assigned approvers review and approve without giving them maker or posting rights', function (): void {
    $run = PayrollRun::factory()->create([
        'status' => PayrollRun::STATUS_PENDING_APPROVAL,
        'submitted_by_user_id' => $this->maker->id,
    ]);

    $this->actingAs($this->approver)->get('/admin/payroll-runs')->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.create', false)->has('runs.data', 1));
    $this->get('/admin/payroll-runs/'.$run->id)->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('can.approve', true)
            ->where('can.submit', false)
            ->where('can.post', false)
            ->where('can.void', false)
            ->where('can.delete', false)
            ->where('can.recalculate', false)
            ->where('can.manage_period_dates', false)
            ->where('approval_blocked_reason', null));
    $this->post('/admin/payroll-runs/'.$run->id.'/approve', ['calculation_revision' => $run->calculation_revision])
        ->assertRedirect('/admin/payroll-runs/'.$run->id)->assertSessionHas('success');

    expect($run->fresh()->status)->toBe(PayrollRun::STATUS_APPROVED)
        ->and($run->fresh()->approved_by_user_id)->toBe($this->approver->id);
    $this->post('/admin/payroll-runs/'.$run->id.'/post', ['calculation_revision' => $run->calculation_revision])->assertForbidden();
    $this->post('/admin/payroll-runs/'.$run->id.'/void', ['calculation_revision' => $run->calculation_revision])->assertForbidden();
    $this->get('/admin/payroll-runs/create')->assertForbidden();
});

it('refuses the submitter even when they also hold an approval role', function (): void {
    $this->approver->assignRole('payroll-officer');
    $run = PayrollRun::factory()->computed()->create();
    $run = app(SubmitPayrollRunForApprovalAction::class)->execute($run, $this->approver->id);

    $this->actingAs($this->approver)->get('/admin/payroll-runs/'.$run->id)->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.approve', false)->where('approval_blocked_reason', 'You prepared or submitted this payroll. Another authorised approver must approve it.'));
    $this->post('/admin/payroll-runs/'.$run->id.'/approve', ['calculation_revision' => $run->calculation_revision])->assertForbidden();
    expect(fn () => app(ApprovePayrollRunAction::class)->execute($run, $this->approver->id))->toThrow(DomainException::class);
    expect($run->fresh()->status)->toBe(PayrollRun::STATUS_PENDING_APPROVAL);
});

it('blocks an original creator even when someone else submits their payroll', function (): void {
    $this->actingAs($this->approver);
    $run = app(GeneratePayrollRunAction::class)->execute(PayPeriod::factory()->monthly(2026, 5)->open()->create());
    $run = app(SubmitPayrollRunForApprovalAction::class)->execute($run, $this->maker->id);

    expect(app(PayrollRunPolicy::class)->approve($this->approver, $run))->toBeFalse();
    expect(fn () => app(ApprovePayrollRunAction::class)->execute($run, $this->approver->id))->toThrow(DomainException::class);
});

it('blocks the explicit recalculation actor without requiring a web login', function (): void {
    $run = PayrollRun::factory()->computed()->create();
    $retried = app(RetryPayrollRunAction::class)->execute($run, $this->approver->id, $run->calculation_revision);
    $pending = app(SubmitPayrollRunForApprovalAction::class)->execute($retried, $this->maker->id);

    expect(Auth::id())->toBeNull();
    expect(fn () => app(ApprovePayrollRunAction::class)->execute($pending, $this->approver->id))->toThrow(DomainException::class);
});

it('blocks the explicit date-change actor whose edit recalculated the payroll', function (): void {
    $period = PayPeriod::factory()->monthly(2026, 5)->open()->create();
    $run = app(GeneratePayrollRunAction::class)->execute($period);
    app(UpdatePayPeriodDatesAction::class)->execute($period, [
        'start_date' => '2026-06-01', 'end_date' => '2026-06-30', 'cutoff_date' => '2026-07-02',
    ], $this->approver->id, 'Correct earning period', $period->revision);
    $pending = app(SubmitPayrollRunForApprovalAction::class)->execute($run->fresh(), $this->maker->id);

    expect(Auth::id())->toBeNull();
    expect(fn () => app(ApprovePayrollRunAction::class)->execute($pending, $this->approver->id))->toThrow(DomainException::class);
});

it('blocks authenticated calculation revision changes from self approval', function (): void {
    $run = PayrollRun::factory()->computed()->create();
    $this->actingAs($this->approver);
    $run->update(['calculation_revision' => (string) Str::uuid()]);
    $pending = app(SubmitPayrollRunForApprovalAction::class)->execute($run, $this->maker->id);

    expect(fn () => app(ApprovePayrollRunAction::class)->execute($pending, $this->approver->id))->toThrow(DomainException::class);
});

it('enforces self approval for native platform administrators beyond the gate bypass', function (): void {
    $platform = User::factory()->withoutLmsMirror()->create()->fresh();
    $platform->assignRole('platform-admin');
    $this->actingAs($platform);
    $run = PayrollRun::factory()->create([
        'status' => PayrollRun::STATUS_PENDING_APPROVAL,
        'submitted_by_user_id' => $this->maker->id,
    ]);
    $before = $run->fresh()->getAttributes();

    $this->get('/admin/payroll-runs/'.$run->id)->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.approve', false));
    $this->post('/admin/payroll-runs/'.$run->id.'/approve', ['calculation_revision' => $run->calculation_revision])
        ->assertRedirect()->assertSessionHas('error');

    expect($run->fresh()->getAttributes())->toBe($before);
});

it('does not treat unrelated or other-school audit records as preparation', function (): void {
    $run = PayrollRun::factory()->create(['status' => PayrollRun::STATUS_PENDING_APPROVAL]);
    $other = School::factory()->create();
    foreach ([
        ['school_id' => $other->id, 'auditable_type' => PayrollRun::class, 'action' => 'created', 'after' => []],
        ['school_id' => $run->school_id, 'auditable_type' => PayPeriod::class, 'action' => 'created', 'after' => []],
        ['school_id' => $run->school_id, 'auditable_type' => PayrollRun::class, 'action' => 'updated', 'after' => ['bulk_pdf_zip_path' => 'test.zip']],
    ] as $attributes) {
        AuditLog::query()->create($attributes + ['auditable_id' => $run->id, 'actor_id' => $this->approver->id, 'created_at' => now()]);
    }

    expect(app(ApprovePayrollRunAction::class)->execute($run, $this->approver->id)->status)->toBe(PayrollRun::STATUS_APPROVED);
});

it('rejects foreign payroll reads and approval even when identifiers are supplied directly', function (): void {
    $other = School::factory()->create();
    $period = PayPeriod::factory()->create(['school_id' => $other->id]);
    $foreign = PayrollRun::factory()->create(['school_id' => $other->id, 'pay_period_id' => $period->id, 'status' => PayrollRun::STATUS_PENDING_APPROVAL]);
    $policy = app(PayrollRunPolicy::class);

    expect($policy->view($this->approver, $foreign))->toBeFalse()
        ->and($policy->approve($this->approver, $foreign))->toBeFalse();
    $this->actingAs($this->approver)->get('/admin/payroll-runs/'.$foreign->id)->assertNotFound();
    $this->post('/admin/payroll-runs/'.$foreign->id.'/approve', ['calculation_revision' => $foreign->calculation_revision])->assertNotFound();
    $this->get('/admin/payroll-runs')->assertOk()->assertInertia(fn ($page) => $page->has('runs.data', 0));
    expect(fn () => app(ApprovePayrollRunAction::class)->execute($foreign, $this->approver->id))->toThrow(DomainException::class);
});

it('reloads role revocations before approval rather than trusting a cached role', function (): void {
    $run = PayrollRun::factory()->create(['status' => PayrollRun::STATUS_PENDING_APPROVAL]);
    expect($this->approver->hasRole('payroll-approver'))->toBeTrue();
    User::query()->findOrFail($this->approver->id)->removeRole('payroll-approver');

    expect(fn () => app(ApprovePayrollRunAction::class)->execute($run, $this->approver->id))->toThrow(DomainException::class);
    expect($run->fresh()->status)->toBe(PayrollRun::STATUS_PENDING_APPROVAL);
});

it('requires the actor to belong to the current school for direct approval', function (): void {
    $run = PayrollRun::factory()->create(['status' => PayrollRun::STATUS_PENDING_APPROVAL]);
    $this->approver->forceFill(['school_id' => School::factory()->create()->id])->save();

    expect(fn () => app(ApprovePayrollRunAction::class)->execute($run, $this->approver->id))->toThrow(DomainException::class);
});

it('preserves finalized payroll and its original approver when roles are revoked', function (): void {
    $run = PayrollRun::factory()->approved()->create(['approved_by_user_id' => $this->approver->id]);
    $before = $run->fresh()->getAttributes();
    $this->approver->removeRole('payroll-approver');

    expect(fn () => app(ApprovePayrollRunAction::class)->execute($run, $this->approver->id))->toThrow(DomainException::class);
    expect($run->fresh()->getAttributes())->toBe($before);
});
