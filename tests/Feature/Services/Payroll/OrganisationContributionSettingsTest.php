<?php

declare(strict_types=1);

use App\Actions\Payroll\GeneratePayrollRunAction;
use App\Actions\Payroll\UpdateOrganisationContributions;
use App\Jobs\Payroll\ComputeEmployeePayslipJob;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\OrganisationContributionPolicy;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Models\Pas\StatutoryContribution;
use App\Models\User;
use App\Services\Payroll\PayrollComputationService;
use App\Services\Statutory\Exceptions\NoEffectiveContributionException;
use App\Services\Statutory\OrganisationContributionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;

function phase8Policy(array $disabled = [], array $paid = [], string $date = '2026-01-01'): OrganisationContributionPolicy
{
    return app(UpdateOrganisationContributions::class)->execute(School::current(), [
        'disabled_contribution_codes' => $disabled,
        'employer_paid_contribution_codes' => $paid,
        'contributions_effective_from' => $date,
        'contributions_reason' => 'Approved organisation payroll configuration',
    ], User::factory()->create()->id);
}

beforeEach(function (): void {
    foreach (['sss', 'philhealth', 'pagibig', 'bir'] as $state) {
        StatutoryContribution::factory()->{$state}()->create(['effective_from' => '2024-01-01']);
    }
    $this->profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 4_500_000, 'date_hired' => '2024-01-01', 'is_active' => true]);
    $this->period = PayPeriod::factory()->monthly(2026, 5)->open()->create();
    $this->engine = app(PayrollComputationService::class);
});

it('disables every statutory share while leaving earnings unchanged', function (): void {
    phase8Policy(array_keys(OrganisationContributionSettings::DEFAULT_CONTRIBUTIONS));
    $result = $this->engine->compute($this->profile, $this->period->toPayPeriodInput());
    expect($result->grossPay->centavos())->toBe(4_500_000)
        ->and($result->netPay->centavos())->toBe(4_500_000)
        ->and($result->totalEmployerContributions->centavos())->toBe(0);
});

it('applies one disabled contribution only inside its organisation', function (): void {
    $original = School::current();
    phase8Policy(['SSS']);
    $result = $this->engine->compute($this->profile, $this->period->toPayPeriodInput());
    expect($result->sssEmployee->centavos())->toBe(0)->and($result->sssEmployer->centavos())->toBe(0);

    $other = School::factory()->create();
    $other->makeCurrent();
    $profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 4_500_000, 'date_hired' => '2024-01-01', 'is_active' => true]);
    $result = $this->engine->compute($profile, $this->period->toPayPeriodInput());
    expect($result->sssEmployee->centavos())->toBeGreaterThan(0);
    expect(fn () => app(OrganisationContributionSettings::class)->forSchool($original))->toThrow(DomainException::class);
    expect(fn () => app(UpdateOrganisationContributions::class)->execute($original, [], 1))->toThrow(DomainException::class);
    expect(fn () => $this->engine->compute($this->profile, $this->period->toPayPeriodInput()))->toThrow(DomainException::class);
});

it('retains employee exemptions when organisation contributions are enabled', function (): void {
    phase8Policy();
    $this->profile->update(['exempted_contribution_codes' => ['SSS']]);
    $result = $this->engine->compute($this->profile, $this->period->toPayPeriodInput());
    expect($result->sssEmployee->centavos())->toBe(0)->and($result->sssEmployer->centavos())->toBe(0);
});

it('transfers an employer-paid employee share without understating liability or reducing taxable income', function (): void {
    $before = $this->engine->compute($this->profile, $this->period->toPayPeriodInput());
    phase8Policy([], ['SSS']);
    $after = $this->engine->compute($this->profile, $this->period->toPayPeriodInput());
    expect($after->sssEmployee->centavos())->toBe(0)
        ->and($after->sssEmployer->centavos())->toBe($before->sssEmployer->centavos() + $before->sssEmployee->centavos())
        ->and($after->taxableIncome->centavos())->toBe($before->taxableIncome->centavos() + $before->sssEmployee->centavos());
});

it('selects an append-only decision by earning period end including the boundary date', function (): void {
    $first = phase8Policy(['SSS'], [], '2026-05-31');
    phase8Policy(['PHILHEALTH'], [], '2026-06-01');
    $settings = app(OrganisationContributionSettings::class);
    expect($settings->snapshot(School::current(), CarbonImmutable::parse('2026-05-30'))['disabled_codes'])->toBe([])
        ->and($settings->snapshot(School::current(), CarbonImmutable::parse('2026-05-31'))['policy_id'])->toBe($first->id)
        ->and($settings->snapshot(School::current(), CarbonImmutable::parse('2026-06-01'))['disabled_codes'])->toBe(['PHILHEALTH']);
    expect(fn () => $first->update(['reason' => 'Rewrite history']))->toThrow(DomainException::class);
    expect(fn () => $first->delete())->toThrow(DomainException::class);
    $this->assertDatabaseHas('pas_organisation_contribution_policies', ['id' => $first->id, 'reason' => 'Approved organisation payroll configuration']);
});

it('requires an explanation and valid contribution codes', function (): void {
    expect(fn () => phase8Policy(['UNKNOWN']))->toThrow(ValidationException::class);
    expect(fn () => app(UpdateOrganisationContributions::class)->execute(School::current(), [
        'disabled_contribution_codes' => [], 'employer_paid_contribution_codes' => [], 'contributions_effective_from' => '2026-01-01', 'contributions_reason' => '   ',
    ], 1))->toThrow(ValidationException::class);
});

it('fails for a missing enabled rate and permits explicit disabling', function (): void {
    StatutoryContribution::query()->where('contribution_code', 'SSS')->delete();
    expect(fn () => $this->engine->compute($this->profile, $this->period->toPayPeriodInput()))->toThrow(NoEffectiveContributionException::class);
    phase8Policy(['SSS']);
    expect($this->engine->compute($this->profile, $this->period->toPayPeriodInput())->sssEmployee->centavos())->toBe(0);
});

it('requires compatible rates or explicit switches for foreign currency payroll', function (): void {
    $other = School::factory()->create(['base_currency' => 'AED']);
    $other->makeCurrent();
    $profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 4_500_000, 'date_hired' => '2024-01-01', 'is_active' => true]);
    expect(fn () => $this->engine->compute($profile, $this->period->toPayPeriodInput()))->toThrow(DomainException::class, 'Configure organisation deductions');
    phase8Policy();
    expect(fn () => $this->engine->compute($profile, $this->period->toPayPeriodInput()))->toThrow(DomainException::class, 'not compatible');
    phase8Policy(array_keys(OrganisationContributionSettings::DEFAULT_CONTRIBUTIONS));
    expect($this->engine->compute($profile, $this->period->toPayPeriodInput())->netPay->centavos())->toBe(4_500_000);
});

it('freezes all monetary results before queued jobs and ignores later policy and salary edits', function (): void {
    Bus::fake();
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    $frozen = $run->policy_snapshot['employee_results'][$this->profile->id];
    $this->profile->update(['basic_salary_centavos' => 9_000_000, 'exempted_contribution_codes' => ['SSS']]);
    phase8Policy(array_keys(OrganisationContributionSettings::DEFAULT_CONTRIBUTIONS));
    StatutoryContribution::query()->where('contribution_code', 'SSS')->delete();
    (new ComputeEmployeePayslipJob($run->id, $this->profile->id, $run->calculation_revision))->handle($this->engine);
    GeneratePayrollRunAction::finalize($run, $run->calculation_revision, $run->pay_period_revision);
    $slip = $run->payslips()->firstOrFail();
    expect($slip->net_pay_centavos)->toBe($frozen['net_pay_centavos'])
        ->and($slip->gross_pay_centavos)->toBe(4_500_000)
        ->and($slip->applied_exemptions)->toBe([])
        ->and($slip->policy_snapshot['disabled_codes'])->toBe([])
        ->and($run->fresh()->status)->toBe(PayrollRun::STATUS_COMPUTED);
});

it('ignores outdated job and callback revisions', function (): void {
    Bus::fake();
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    (new ComputeEmployeePayslipJob($run->id, $this->profile->id, 'old-revision'))->handle($this->engine);
    GeneratePayrollRunAction::finalize($run, 'old-revision', $run->pay_period_revision);
    GeneratePayrollRunAction::fail($run, 'old-revision', $run->pay_period_revision);
    expect($run->payslips()->count())->toBe(0)->and($run->fresh()->status)->toBe(PayrollRun::STATUS_COMPUTING);
});

it('never rewrites completed payroll from delayed jobs or callbacks', function (string $status): void {
    Bus::fake();
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    $job = new ComputeEmployeePayslipJob($run->id, $this->profile->id, $run->calculation_revision);
    $job->handle($this->engine);
    GeneratePayrollRunAction::finalize($run, $run->calculation_revision, $run->pay_period_revision);
    $run->refresh()->update(['status' => $status]);
    $beforeRun = $run->fresh()->getAttributes();
    $beforeSlip = $run->payslips()->firstOrFail()->getAttributes();
    $job->handle($this->engine);
    GeneratePayrollRunAction::finalize($run, $run->calculation_revision, $run->pay_period_revision);
    GeneratePayrollRunAction::fail($run, $run->calculation_revision, $run->pay_period_revision);
    expect($run->fresh()->getAttributes())->toBe($beforeRun)
        ->and($run->payslips()->firstOrFail()->getAttributes())->toBe($beforeSlip);
})->with(['computed', 'pending_approval', 'approved', 'posted', 'voided']);

it('blocks generation while a run is computing or awaiting approval', function (string $status): void {
    PayrollRun::factory()->create(['pay_period_id' => $this->period->id, 'status' => $status]);
    expect(fn () => app(GeneratePayrollRunAction::class)->execute($this->period))->toThrow(DomainException::class, 'locked');
})->with(['computing', 'pending_approval']);

it('lists upcoming decisions without prematurely applying them', function (): void {
    $date = CarbonImmutable::today('Asia/Manila')->addMonth()->toDateString();
    $policy = phase8Policy(['SSS'], [], $date);
    $view = app(OrganisationContributionSettings::class)->forSchool(School::current());
    expect($view['disabled_codes'])->toBe([])
        ->and($view['upcoming_policies'][0]['id'])->toBe($policy->id)
        ->and($view['upcoming_policies'][0]['disabled_codes'])->toBe(['SSS']);
});

it('captures the revision even for a directly constructed job', function (): void {
    Bus::fake();
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    $job = new ComputeEmployeePayslipJob($run->id, $this->profile->id);
    $run->update(['calculation_revision' => 'replacement-calculation']);
    $job->handle($this->engine);
    expect($run->payslips()->count())->toBe(0);
});

it('rejects a queued payroll job running under another organisation', function (): void {
    Bus::fake();
    $run = app(GeneratePayrollRunAction::class)->execute($this->period);
    $job = new ComputeEmployeePayslipJob($run->id, $this->profile->id, $run->calculation_revision);
    School::factory()->create()->makeCurrent();
    expect(fn () => $job->handle($this->engine))->toThrow(ModelNotFoundException::class);
});
