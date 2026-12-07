<?php

declare(strict_types=1);

use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['payroll.lms_role_to_payroll_role' => []]);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->actor->syncRoles(['super-admin']);
    $this->actingAs($this->actor);
    Bus::fake();
});

function phaseNineDates(PayPeriod $period, array $overrides = []): array
{
    return array_replace([
        'start_date' => '2026-06-01',
        'end_date' => '2026-06-30',
        'cutoff_date' => '2026-07-02',
        'revision' => $period->revision,
        'reason' => 'Correct the earning month before approval.',
    ], $overrides);
}

it('edits dates and recalculates every eligible shared run while retaining their identities', function (): void {
    $period = PayPeriod::factory()->monthly(2026, 5)->open()->create();
    $runs = PayrollRun::factory()->computed()->count(2)->create([
        'pay_period_id' => $period->id,
        'calculation_revision' => (string) Str::uuid(),
        'total_net_pay_centavos' => 500_000,
    ]);
    $ids = $runs->modelKeys();
    $revision = $runs->first()->calculation_revision;
    $this->patch("/admin/pay-periods/{$period->id}/dates", phaseNineDates($period))
        ->assertRedirect('/admin/pay-periods')->assertSessionHasNoErrors();

    expect($period->fresh()->start_date->toDateString())->toBe('2026-06-01')
        ->and($period->fresh()->revision)->toBe(2)
        ->and($period->fresh()->code)->toBe('2026-05')
        ->and($period->fresh()->payrollRuns->modelKeys())->toBe($ids);
    foreach ($runs as $run) {
        expect($run->fresh()->pay_period_revision)->toBe(2)
            ->and($run->fresh()->calculation_revision)->not->toBe($revision)
            ->and($run->fresh()->total_net_pay_centavos)->toBe(0)
            ->and($run->fresh()->isCurrentCalculation())->toBeTrue();
    }
});

it('rejects date changes when any shared run is protected even for platform administrators', function (string $status): void {
    $this->actor->syncRoles(['platform-admin']);
    $period = PayPeriod::factory()->monthly(2026, 5)->open()->create();
    $run = PayrollRun::factory()->create(['pay_period_id' => $period->id, 'status' => $status]);
    $eligible = PayrollRun::factory()->computed()->create(['pay_period_id' => $period->id]);
    $before = [$period->fresh()->getRawOriginal(), $run->fresh()->getRawOriginal(), $eligible->fresh()->getRawOriginal()];
    $this->patch("/admin/pay-periods/{$period->id}/dates", phaseNineDates($period))->assertSessionHasErrors('dates');
    expect([$period->fresh()->getRawOriginal(), $run->fresh()->getRawOriginal(), $eligible->fresh()->getRawOriginal()])->toBe($before);
})->with(['computing', 'pending_approval', 'approved', 'posted', 'voided']);

it('rejects date editing by non-administrators', function (string $role): void {
    $this->actor->syncRoles([$role]);
    $period = PayPeriod::factory()->monthly(2026, 5)->open()->create();
    $this->patch("/admin/pay-periods/{$period->id}/dates", phaseNineDates($period))->assertForbidden();
    expect($period->fresh()->revision)->toBe(1);
})->with(['payroll-officer', 'hr', 'auditor', 'employee']);

it('rejects another organisations period and leaves both organisations unchanged', function (): void {
    $current = School::current();
    $other = School::factory()->create();
    $other->makeCurrent();
    $period = PayPeriod::factory()->monthly(2026, 5)->open()->create();
    $run = PayrollRun::factory()->computed()->create(['pay_period_id' => $period->id]);
    $current->makeCurrent();
    $this->patch("/admin/pay-periods/{$period->id}/dates", phaseNineDates($period))->assertNotFound();
    $other->execute(function () use ($period, $run): void {
        expect($period->fresh()->revision)->toBe(1)
            ->and($run->fresh()->status)->toBe('computed');
    });
});

it('rejects an outdated date editor and requires a reason', function (): void {
    $period = PayPeriod::factory()->monthly(2026, 5)->open()->create(['revision' => 2]);
    $this->patch("/admin/pay-periods/{$period->id}/dates", phaseNineDates($period, ['revision' => 1]))->assertSessionHasErrors();
    $this->patch("/admin/pay-periods/{$period->id}/dates", phaseNineDates($period, ['reason' => '']))->assertSessionHasErrors('reason');
    expect($period->fresh()->start_date->toDateString())->toBe('2026-05-01');
});

it('exposes blocking runs and withholds date controls for protected periods', function (): void {
    $period = PayPeriod::factory()->monthly(2026, 5)->open()->create();
    $run = PayrollRun::factory()->approved()->create(['pay_period_id' => $period->id]);
    $this->get('/admin/pay-periods')->assertInertia(fn ($page) => $page
        ->where('can.editDates', true)
        ->where('periods.0.date_edit.allowed', false)
        ->where('periods.0.date_edit.blocking_runs.0.id', $run->id)
        ->where('periods.0.revision', 1));
});

it('refuses stale approval actions from an older screen', function (string $status, string $endpoint): void {
    $run = PayrollRun::factory()->create(['status' => $status, 'calculation_revision' => (string) Str::uuid()]);
    if ($endpoint === 'approve') {
        $reviewer = User::factory()->create();
        $reviewer->assignRole('super-admin');
        $this->actingAs($reviewer);
    }
    $this->post("/admin/payroll-runs/{$run->id}/{$endpoint}", ['calculation_revision' => (string) Str::uuid()])
        ->assertSessionHasErrors('calculation_revision');
    expect($run->fresh()->status)->toBe($status);
})->with([['computed', 'submit'], ['pending_approval', 'approve'], ['approved', 'post']]);

it('requires a reviewed revision even when the caller has administrator privileges', function (): void {
    $this->actor->syncRoles(['platform-admin']);
    $run = PayrollRun::factory()->computed()->create();
    $this->post("/admin/payroll-runs/{$run->id}/submit")->assertSessionHasErrors('calculation_revision');
    expect($run->fresh()->status)->toBe('computed');
});

it('rejects generation from a screen showing previous earning dates', function (): void {
    $period = PayPeriod::factory()->monthly(2026, 5)->open()->create(['revision' => 2]);
    $this->post('/admin/payroll-runs', ['pay_period_id' => $period->id, 'period_revision' => 1])
        ->assertSessionHasErrors('pay_period_id');
    expect(PayrollRun::query()->count())->toBe(0);
});

it('reports a document edit race as a conflict rather than a server error', function (string $suffix): void {
    $run = PayrollRun::factory()->computed()->create();
    $slip = Payslip::factory()->create(['payroll_run_id' => $run->id]);
    $changed = false;
    Payslip::retrieved(function (Payslip $loaded) use ($run, $slip, &$changed): void {
        if (! $changed && $loaded->id === $slip->id) {
            $changed = true;
            DB::table('pas_payroll_runs')->where('id', $run->id)->update(['status' => 'computing']);
        }
    });
    $this->get("/admin/payroll-runs/{$run->id}/payslips/{$slip->id}{$suffix}")->assertStatus(409);
    expect($changed)->toBeTrue();
})->with(['', '/pdf']);

it('does not let platform administrators delete protected payroll', function (string $status): void {
    $this->actor->syncRoles(['platform-admin']);
    $run = PayrollRun::factory()->create(['status' => $status]);
    $this->delete("/admin/payroll-runs/{$run->id}", ['calculation_revision' => $run->calculation_revision])->assertSessionHas('error');
    expect($run->fresh())->not->toBeNull();
})->with(['computing', 'pending_approval', 'approved', 'posted', 'voided']);

it('retries an eligible failed run without creating another run', function (): void {
    $run = PayrollRun::factory()->create(['calculation_error' => 'A previous job failed.', 'calculation_revision' => (string) Str::uuid()]);
    $oldRevision = $run->calculation_revision;
    $this->post("/admin/payroll-runs/{$run->id}/recalculate", ['calculation_revision' => $oldRevision])->assertSessionHas('success');
    expect(PayrollRun::query()->count())->toBe(1)
        ->and($run->fresh()->calculation_error)->toBeNull()
        ->and($run->fresh()->calculation_revision)->not->toBe($oldRevision);
});
