<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Jobs\Payroll\ComputeEmployeePayslipJob;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Services\Payroll\PayrollComputationService;
use App\Services\Statutory\OrganisationContributionSettings;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PreparePayrollRunAction
{
    public function __construct(private readonly OrganisationContributionSettings $settings, private readonly PayrollComputationService $engine) {}

    public function execute(PayPeriod $period, ?PayrollRun $run = null): PayrollRun
    {
        $school = School::current();
        if ($school === null || $school->id !== (int) $period->school_id || DB::transactionLevel() === 0) {
            throw new DomainException('Payroll preparation requires a locked period in the current organisation.');
        }
        if ($run !== null && (! $run->isMutable() || $run->pay_period_id !== $period->id || (int) $run->school_id !== $school->id)) {
            throw new DomainException('Only draft or computed payroll in this period can be recalculated.');
        }
        $profiles = EmployeeProfile::query()->where('school_id', $school->id)->where('is_active', true)->orderBy('id')->get();
        $snapshot = $profiles->isEmpty()
            ? ['school_id' => $school->id, 'currency' => $school->base_currency, 'currency_display' => $school->currency_display, 'rules' => []]
            : $this->settings->snapshot($school, $period->end_date);
        $snapshot['period'] = $period->attributesToArray();
        $snapshot['employee_results'] = [];
        foreach ($profiles as $profile) {
            $snapshot['employee_results'][(string) $profile->id] = ComputeEmployeePayslipJob::snapshotResult($profile, $this->engine->compute($profile, $period->toPayPeriodInput(), $snapshot));
        }
        if ($run !== null) {
            $run->payslips()->eachById(fn ($payslip) => $payslip->delete());
        }
        $run ??= new PayrollRun(['school_id' => $school->id, 'currency' => $school->base_currency, 'pay_period_id' => $period->id]);
        $run->forceFill([
            'status' => $profiles->isEmpty() ? PayrollRun::STATUS_COMPUTED : PayrollRun::STATUS_COMPUTING,
            'total_employees' => $profiles->count(),
            'total_employee_deductions_centavos' => 0,
            'total_employer_contributions_centavos' => 0,
            'total_net_pay_centavos' => 0,
            'started_at' => now(),
            'computed_at' => $profiles->isEmpty() ? now() : null,
            'calculation_revision' => (string) Str::uuid(),
            'pay_period_revision' => $period->revision,
            'calculation_error' => null,
            'policy_snapshot' => $snapshot,
            'bulk_pdf_zip_path' => null,
            'bulk_pdf_built_at' => null,
        ])->save();
        $run->setRelation('payPeriod', $period);
        if ($profiles->isNotEmpty()) {
            DB::afterCommit(static fn () => GeneratePayrollRunAction::dispatch($run));
        }

        return $run;
    }
}
