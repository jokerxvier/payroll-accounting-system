<?php

declare(strict_types=1);

use App\Actions\Payroll\CorrectLegacySssEmployerRate;
use App\Models\Pas\AuditLog;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Models\Pas\StatutoryContribution;
use App\Models\User;
use App\Services\Statutory\Sss2025Schedule;
use Database\Seeders\StatutoryContributionSeeder;

beforeEach(function (): void {
    $this->rate = StatutoryContribution::factory()->sss()->create([
        'label' => 'SSS Contribution (2025)', 'application_order' => 10, 'applies_to' => StatutoryContribution::APPLIES_TO_GROSS_PAY,
        'effective_from' => '2025-01-01', 'effective_to' => null, 'currency' => 'PHP',
        'rules' => ['bands' => Sss2025Schedule::bands(legacy: true)], 'notes' => Sss2025Schedule::LEGACY_NOTES,
    ]);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->actor->assignRole('platform-admin');
    $this->period = PayPeriod::factory()->monthly(2026, 5)->create();
});

it('defaults to a read-only correction impact review and never repairs during reseeding', function (): void {
    $before = $this->rate->fresh()->getAttributes();
    $report = app(CorrectLegacySssEmployerRate::class)->execute();
    expect($report['applied'])->toBeFalse()->and($report['corrected_rate_ids'])->toBe([$this->rate->id]);
    $this->seed(StatutoryContributionSeeder::class);
    expect($this->rate->fresh()->getAttributes())->toBe($before);
    $this->artisan('payroll:correct-sss-2025')->expectsOutput('Dry run only. No data changed.')->assertSuccessful();
});

it('corrects only the exact legacy seed and marks mutable payroll for regeneration while preserving finalized amounts', function (): void {
    $computed = PayrollRun::factory()->create(['pay_period_id' => $this->period->id, 'status' => 'computed']);
    $slip = Payslip::factory()->create(['payroll_run_id' => $computed->id, 'audit_lines' => [['code' => 'SSS_EMPLOYER', 'amount' => 315_000]], 'net_pay_centavos' => 123_456]);
    $other = School::factory()->create();
    $approved = $other->execute(function (): PayrollRun {
        $period = PayPeriod::factory()->monthly(2026, 5)->create();
        $run = PayrollRun::factory()->create(['pay_period_id' => $period->id, 'status' => 'approved']);
        Payslip::factory()->create(['payroll_run_id' => $run->id, 'audit_lines' => [['code' => 'SSS_EMPLOYER', 'amount' => 315_000]]]);

        return $run;
    });
    $approvedBefore = $approved->fresh()->getAttributes();
    $slipBefore = $slip->fresh()->getAttributes();
    $report = app(CorrectLegacySssEmployerRate::class)->execute(true, $this->actor, 'Correct confirmed original 2025 seed defect');
    expect($report['affected_runs'])->toHaveCount(2)
        ->and($computed->fresh()->status)->toBe('draft')
        ->and($approved->fresh()->getAttributes())->toBe($approvedBefore)
        ->and($slip->fresh()->getAttributes())->toBe($slipBefore)
        ->and($this->rate->fresh()->rules['bands'][60]['employer_share'])->toBe(350_000);
    $audit = AuditLog::withoutGlobalScopes()->where('action', 'sss_rate_corrected')->where('auditable_type', StatutoryContribution::class)->firstOrFail();
    expect($audit->actor_id)->toBe($this->actor->id)->and($audit->school_id)->toBeNull()
        ->and($audit->before['rules']['bands'][60]['employer_share'])->toBe(315_000)
        ->and($audit->after['reason'])->toBe('Correct confirmed original 2025 seed defect');
    expect(app(CorrectLegacySssEmployerRate::class)->execute(true, $this->actor, 'Second reviewed attempt')['corrected_rate_ids'])->toBe([]);
});

it('skips customised tables even if their employer rate is still nine percent', function (): void {
    $rules = $this->rate->rules;
    $rules['bands'][0]['employee_share'] = 23_456;
    $this->rate->update(['rules' => $rules]);
    $report = app(CorrectLegacySssEmployerRate::class)->execute(true, $this->actor, 'Reviewed repair');
    expect($report['corrected_rate_ids'])->toBe([])->and($report['skipped_rate_ids'])->toBe([$this->rate->id])
        ->and($this->rate->fresh()->rules)->toBe($rules);
});

it('rejects an apply without a native platform administrator and reason', function (): void {
    expect(fn () => app(CorrectLegacySssEmployerRate::class)->execute(true))->toThrow(DomainException::class);
    expect(fn () => app(CorrectLegacySssEmployerRate::class)->execute(true, $this->actor, ' '))->toThrow(DomainException::class);
    $tenantAdmin = User::factory()->create();
    $tenantAdmin->assignRole('super-admin');
    expect(fn () => app(CorrectLegacySssEmployerRate::class)->execute(true, $tenantAdmin, 'Reviewed'))->toThrow(DomainException::class);
});

it('rolls back repair while affected payroll is still computing', function (): void {
    PayrollRun::factory()->create(['pay_period_id' => $this->period->id, 'status' => 'computing']);
    expect(fn () => app(CorrectLegacySssEmployerRate::class)->execute(true, $this->actor, 'Reviewed'))->toThrow(DomainException::class, 'currently computing');
    expect($this->rate->fresh()->rules)->toBe(['bands' => Sss2025Schedule::bands(legacy: true)]);
});
