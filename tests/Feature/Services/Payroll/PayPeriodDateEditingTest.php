<?php

declare(strict_types=1);

use App\Actions\Payroll\ApprovePayrollRunAction;
use App\Actions\Payroll\CreatePayPeriodAction;
use App\Actions\Payroll\DeletePayrollRunAction;
use App\Actions\Payroll\GeneratePayrollRunAction;
use App\Actions\Payroll\PostPayrollRunAction;
use App\Actions\Payroll\RetryPayrollRunAction;
use App\Actions\Payroll\SubmitPayrollRunForApprovalAction;
use App\Actions\Payroll\UpdatePayPeriodDatesAction;
use App\Jobs\Payroll\ComputeEmployeePayslipJob;
use App\Models\Pas\AuditLog;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Models\Pas\StatutoryContribution;
use App\Models\User;
use App\Services\Payroll\PayrollComputationService;
use App\Services\Statutory\Exceptions\NoEffectiveContributionException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function finishDateEditingRun(PayrollRun $run): PayrollRun
{
    foreach (array_keys($run->policy_snapshot['employee_results'] ?? []) as $profileId) {
        (new ComputeEmployeePayslipJob($run->id, (int) $profileId, $run->calculation_revision, $run->pay_period_revision))->handle(app(PayrollComputationService::class));
    }
    GeneratePayrollRunAction::finalize($run, $run->calculation_revision, $run->pay_period_revision);

    return $run->fresh();
}

function junePayrollDates(): array
{
    return ['start_date' => '2026-06-01', 'end_date' => '2026-06-30', 'cutoff_date' => '2026-07-02'];
}

beforeEach(function (): void {
    $this->actor = User::factory()->create();
    $this->period = PayPeriod::factory()->monthly(2026, 5)->open()->create();
    foreach (['sss', 'philhealth', 'pagibig', 'bir'] as $state) {
        StatutoryContribution::factory()->{$state}()->create(['effective_from' => '2024-01-01']);
    }
    Bus::fake();
});

it('creates complete calendar windows and rejects cross-frequency overlap', function (): void {
    $create = app(CreatePayPeriodAction::class);
    $first = $create->execute(['code' => 'JUN-FIRST', 'frequency' => 'semi_monthly', 'status' => 'open', 'start_date' => '2026-06-01', 'end_date' => '2026-06-15', 'cutoff_date' => null]);
    $second = $create->execute(['code' => 'JUN-LAST', 'frequency' => 'semi_monthly', 'status' => 'open', 'start_date' => '2026-06-16', 'end_date' => '2026-06-30', 'cutoff_date' => '2026-07-01']);
    expect($first->revision)->toBe(1)->and($second->revision)->toBe(1);
    expect(fn () => $create->execute(junePayrollDates() + ['code' => 'JUN-MONTH', 'frequency' => 'monthly', 'status' => 'open']))->toThrow(ValidationException::class, 'overlap');
});

it('rejects shifted calendar windows and cutoff before earning end', function (array $changes): void {
    $payload = array_merge(junePayrollDates(), ['code' => 'NEW', 'frequency' => 'monthly', 'status' => 'open'], $changes);
    expect(fn () => app(CreatePayPeriodAction::class)->execute($payload))->toThrow(ValidationException::class);
})->with([
    [['start_date' => '2026-06-02', 'end_date' => '2026-07-01']],
    [['frequency' => 'semi_monthly', 'start_date' => '2026-06-02', 'end_date' => '2026-06-16']],
    [['cutoff_date' => '2026-06-29']],
]);

it('allows the same dates and code in another organisation', function (): void {
    School::factory()->create()->makeCurrent();
    $created = app(CreatePayPeriodAction::class)->execute(['code' => $this->period->code, 'frequency' => 'monthly', 'status' => 'open', 'start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'cutoff_date' => null]);
    expect($created->school_id)->not->toBe($this->period->school_id);
});

it('recalculates every shared run in place with a fresh cohort and discards stale jobs and artifacts', function (): void {
    $oldProfile = EmployeeProfile::factory()->create(['date_hired' => '2024-01-01', 'is_active' => true]);
    $first = finishDateEditingRun(app(GeneratePayrollRunAction::class)->execute($this->period));
    $second = finishDateEditingRun(app(GeneratePayrollRunAction::class)->execute($this->period));
    $first->update(['bulk_pdf_zip_path' => 'old.zip', 'bulk_pdf_built_at' => now()]);
    $oldJob = new ComputeEmployeePayslipJob($first->id, $oldProfile->id, $first->calculation_revision, 1);
    $oldProfile->update(['is_active' => false]);
    $newProfile = EmployeeProfile::factory()->create(['date_hired' => '2026-06-01', 'is_active' => true, 'basic_salary_centavos' => 6_000_000]);
    $period = app(UpdatePayPeriodDatesAction::class)->execute($this->period, junePayrollDates(), $this->actor->id, 'Correct earning month', 1);
    expect($period->revision)->toBe(2)->and(PayrollRun::query()->count())->toBe(2);
    foreach ([$first, $second] as $oldRun) {
        $run = $oldRun->fresh();
        expect($run->id)->toBe($oldRun->id)->and($run->calculation_revision)->not->toBe($oldRun->calculation_revision)
            ->and($run->pay_period_revision)->toBe(2)->and($run->status)->toBe('computing')
            ->and($run->payslips()->count())->toBe(0)->and($run->total_net_pay_centavos)->toBe(0)
            ->and($run->bulk_pdf_zip_path)->toBeNull()->and($run->bulk_pdf_built_at)->toBeNull()
            ->and(array_keys($run->policy_snapshot['employee_results']))->toBe([$newProfile->id]);
    }
    $oldJob->handle(app(PayrollComputationService::class));
    GeneratePayrollRunAction::finalize($first, $first->calculation_revision, 1);
    GeneratePayrollRunAction::fail($first, $first->calculation_revision, 1);
    expect($first->fresh()->status)->toBe('computing')->and($first->payslips()->count())->toBe(0);
    $done = finishDateEditingRun($first->fresh());
    expect($done->status)->toBe('computed')->and($done->payslips()->sole()->gross_pay_centavos)->toBe(6_000_000);
    $audit = AuditLog::query()->where('action', 'dates_recalculated')->sole();
    expect($audit->actor_id)->toBe($this->actor->id)->and($audit->after['reason'])->toBe('Correct earning month');
});

it('blocks shared date edits for every protected status without changing any data', function (string $status): void {
    PayrollRun::factory()->computed()->create(['pay_period_id' => $this->period->id]);
    PayrollRun::factory()->create(['pay_period_id' => $this->period->id, 'status' => $status]);
    $before = $this->period->fresh()->getAttributes();
    expect(fn () => app(UpdatePayPeriodDatesAction::class)->execute($this->period, junePayrollDates(), $this->actor->id, 'Correct dates', 1))->toThrow(DomainException::class);
    expect($this->period->fresh()->getAttributes())->toBe($before);
    Bus::assertNothingBatched();
})->with(['computing', 'pending_approval', 'approved', 'posted', 'voided']);

it('rejects a stale period form and cross-tenant models', function (): void {
    $this->period->update(['revision' => 2]);
    expect(fn () => app(UpdatePayPeriodDatesAction::class)->execute($this->period, junePayrollDates(), $this->actor->id, 'Correct dates', 1))->toThrow(DomainException::class, 'changed');
    School::factory()->create()->makeCurrent();
    expect(fn () => app(UpdatePayPeriodDatesAction::class)->execute($this->period, junePayrollDates(), $this->actor->id, 'Correct dates', 2))->toThrow(DomainException::class, 'organisation');
});

it('allows cutoff-only edits of unchanged legacy earning ranges despite legacy overlap', function (): void {
    $legacy = PayPeriod::factory()->create(['frequency' => 'semi_monthly', 'start_date' => '2026-05-02', 'end_date' => '2026-05-16', 'cutoff_date' => '2026-05-16']);
    $updated = app(UpdatePayPeriodDatesAction::class)->execute($legacy, ['start_date' => '2026-05-02', 'end_date' => '2026-05-16', 'cutoff_date' => '2026-05-20'], $this->actor->id, 'Adjust cutoff', 1);
    expect($updated->revision)->toBe(2)->and($updated->start_date->toDateString())->toBe('2026-05-02');
});

it('rolls back dates and all old results when preparation fails', function (): void {
    EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    $run = finishDateEditingRun(app(GeneratePayrollRunAction::class)->execute($this->period));
    $oldRun = $run->getAttributes();
    $oldSlip = $run->payslips()->sole()->getAttributes();
    StatutoryContribution::query()->where('contribution_code', 'SSS')->delete();
    expect(fn () => app(UpdatePayPeriodDatesAction::class)->execute($this->period, junePayrollDates(), $this->actor->id, 'Correct dates', 1))->toThrow(NoEffectiveContributionException::class);
    expect($this->period->fresh()->revision)->toBe(1)->and($run->fresh()->getAttributes())->toBe($oldRun)
        ->and($run->payslips()->sole()->getAttributes())->toBe($oldSlip);
});

it('keeps failed runs non-postable and retries with a fresh revision', function (): void {
    EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    GeneratePayrollRunAction::fail($run, $run->calculation_revision, $run->pay_period_revision);
    $failed = $run->fresh();
    expect($failed->status)->toBe('draft')->and($failed->calculation_error)->not->toBeNull()->and($failed->isSubmittable())->toBeFalse()->and($failed->isPostable())->toBeFalse();
    $retried = app(RetryPayrollRunAction::class)->execute($failed, $this->actor->id, $failed->calculation_revision);
    expect($retried->id)->toBe($run->id)->and($retried->calculation_revision)->not->toBe($run->calculation_revision)->and($retried->calculation_error)->toBeNull();
    GeneratePayrollRunAction::fail($run, $run->calculation_revision, $run->pay_period_revision);
    expect(finishDateEditingRun($retried)->status)->toBe('computed');
    expect(fn () => app(RetryPayrollRunAction::class)->execute($retried, $this->actor->id, $run->calculation_revision))->toThrow(DomainException::class);
});

it('rejects stale period revisions in jobs and completion callbacks', function (): void {
    $profile = EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    $this->period->update(['revision' => 2]);
    (new ComputeEmployeePayslipJob($run->id, $profile->id, $run->calculation_revision, 1))->handle(app(PayrollComputationService::class));
    GeneratePayrollRunAction::finalize($run, $run->calculation_revision, $run->pay_period_revision);
    expect($run->fresh()->status)->toBe('computing')->and($run->payslips()->count())->toBe(0);
});

it('requires submit and approval and rejects previously reviewed run revisions', function (): void {
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    expect(fn () => app(PostPayrollRunAction::class)->execute($run, $this->actor->id))->toThrow(DomainException::class);
    $submitted = app(SubmitPayrollRunForApprovalAction::class)->execute($run, $this->actor->id);
    $approver = User::factory()->create(['school_id' => School::current()->id]);
    $approver->assignRole('super-admin');
    $approved = app(ApprovePayrollRunAction::class)->execute($submitted, $approver->id);
    expect($approved->isPostable())->toBeTrue();
    expect(app(PostPayrollRunAction::class)->execute($approved, $this->actor->id)->status)->toBe('posted');
    expect($this->period->fresh()->status)->toBe('closed');
});

it('blocks stale submit and delete requests after a newer recalculation', function (): void {
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    app(RetryPayrollRunAction::class)->execute($run, $this->actor->id, $run->calculation_revision);
    expect(fn () => app(SubmitPayrollRunForApprovalAction::class)->execute($run, $this->actor->id))->toThrow(DomainException::class, 'changed');
    expect(fn () => app(DeletePayrollRunAction::class)->execute($run, $this->actor->id))->toThrow(DomainException::class, 'changed');
});

it('prevents deletion of protected runs even directly through the model', function (string $status): void {
    $run = PayrollRun::factory()->create(['pay_period_id' => $this->period->id, 'status' => $status]);
    expect(fn () => $run->delete())->toThrow(DomainException::class);
    expect(fn () => app(DeletePayrollRunAction::class)->execute($run, $this->actor->id))->toThrow(DomainException::class);
    $this->assertModelExists($run);
})->with(['computing', 'pending_approval', 'approved', 'posted', 'voided']);

it('deletes an editable run without reopening its period', function (): void {
    $run = PayrollRun::factory()->computed()->create(['pay_period_id' => $this->period->id]);
    $this->period->update(['status' => 'closed']);
    app(DeletePayrollRunAction::class)->execute($run, $this->actor->id);
    expect($this->period->fresh()->status)->toBe('closed');
    $this->assertModelMissing($run);
});

it('does not dispatch a calculation from a rolled-back outer transaction', function (): void {
    EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    try {
        DB::transaction(function (): void {
            app(GeneratePayrollRunAction::class)->execute($this->period);
            throw new RuntimeException('Abort enclosing operation');
        });
    } catch (RuntimeException) {
    }
    Bus::assertNothingBatched();
    expect(PayrollRun::query()->count())->toBe(0);
});

it('records dispatch failures as retryable drafts after the transaction commits', function (): void {
    EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    Bus::shouldReceive('batch')->once()->andThrow(new RuntimeException('Queue connection unavailable'));
    $run = app(GeneratePayrollRunAction::class)->execute($this->period)->fresh();
    expect($run->status)->toBe('draft')->and($run->calculation_error)->not->toBeNull()
        ->and($run->isSubmittable())->toBeFalse()->and($run->isPostable())->toBeFalse();
});

it('selects newly effective rules on the edited period end', function (): void {
    EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    $run = finishDateEditingRun(app(GeneratePayrollRunAction::class)->execute($this->period));
    StatutoryContribution::query()->where('contribution_code', 'SSS')->update(['effective_to' => '2026-06-01']);
    $newRule = StatutoryContribution::factory()->sss()->create(['effective_from' => '2026-06-01']);
    app(UpdatePayPeriodDatesAction::class)->execute($this->period, junePayrollDates(), $this->actor->id, 'Correct period across rate boundary', 1);
    $snapshot = $run->fresh()->policy_snapshot;
    expect($snapshot['period_end'])->toBe('2026-06-30')
        ->and(collect($snapshot['rules'])->firstWhere('contribution_code', 'SSS')['id'])->toBe($newRule->id);
});

it('does not reinterpret explicit null legacy callback revisions as the current revision', function (): void {
    $profile = EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    $job = new ComputeEmployeePayslipJob($run->id, $profile->id, null, 1);
    expect($job->calculationRevision)->toBeNull();
    $job->handle(app(PayrollComputationService::class));
    GeneratePayrollRunAction::fail($run, null, 1);
    GeneratePayrollRunAction::finalize($run, null, 1);
    expect($run->fresh()->status)->toBe('computing')->and($run->payslips()->count())->toBe(0);
});

it('preserves an explicitly null period revision and refuses to write the current calculation', function (): void {
    $profile = EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    $job = new ComputeEmployeePayslipJob($run->id, $profile->id, $run->calculation_revision, null);
    expect($job->payPeriodRevision)->toBeNull();
    $job->handle(app(PayrollComputationService::class));
    expect($run->payslips()->count())->toBe(0)->and($run->fresh()->status)->toBe('computing');

    $current = new ComputeEmployeePayslipJob($run->id, $profile->id);
    expect($current->calculationRevision)->toBe($run->calculation_revision)
        ->and($current->payPeriodRevision)->toBe($run->pay_period_revision);
    $current->handle(app(PayrollComputationService::class));
    expect($run->payslips()->count())->toBe(1);
});

it('makes an incomplete completed batch retryable without publishing its partial totals', function (): void {
    EmployeeProfile::factory()->count(2)->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    GeneratePayrollRunAction::finalize($run, $run->calculation_revision, $run->pay_period_revision);
    expect($run->fresh()->status)->toBe('draft')->and($run->fresh()->calculation_error)->not->toBeNull()
        ->and($run->fresh()->total_net_pay_centavos)->toBe(0)->and($run->fresh()->isSubmittable())->toBeFalse();
});

it('ignores old callbacks that supply a reloaded model without captured revision context', function (): void {
    $profile = EmployeeProfile::factory()->create(['is_active' => true, 'date_hired' => '2024-01-01']);
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    GeneratePayrollRunAction::fail($run, $run->calculation_revision, $run->pay_period_revision);
    $new = app(RetryPayrollRunAction::class)->execute($run->fresh(), $this->actor->id, $run->calculation_revision);
    (new ComputeEmployeePayslipJob($new->id, $profile->id, $new->calculation_revision, $new->pay_period_revision))->handle(app(PayrollComputationService::class));
    GeneratePayrollRunAction::finalize($run->fresh());
    GeneratePayrollRunAction::fail($run->fresh());
    expect($new->fresh()->status)->toBe('computing')->and($new->fresh()->calculation_error)->toBeNull();
    GeneratePayrollRunAction::finalize($new, $new->calculation_revision, $new->pay_period_revision);
    expect($new->fresh()->status)->toBe('computed');
});
