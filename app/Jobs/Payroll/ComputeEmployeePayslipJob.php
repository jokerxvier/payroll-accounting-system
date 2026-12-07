<?php

declare(strict_types=1);

namespace App\Jobs\Payroll;

use App\Actions\Payroll\GeneratePayrollRunAction;
use App\Actions\Payroll\LockPayrollRunAction;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Services\Payroll\PayrollComputationResult;
use App\Services\Payroll\PayrollComputationService;
use App\Services\Payroll\PayrollLineItem;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Compute a single employee's payslip and persist it under a payroll run.
 *
 * Dispatched by {@see GeneratePayrollRunAction} as a
 * batch — one job per active employee per run. Idempotent at the DB layer
 * via the unique (payroll_run_id, employee_profile_id) constraint, so a
 * retry that races a successful first attempt fails fast at insert.
 *
 * The job snapshots the engine's full result (totals + audit lines + applied
 * exemptions) into a `Payslip` row. History stays stable even if the
 * employee profile, contribution rates, or exemption list change later.
 */
final class ComputeEmployeePayslipJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public readonly ?string $calculationRevision;

    public readonly ?int $payPeriodRevision;

    public function __construct(
        public readonly int $payrollRunId,
        public readonly int $employeeProfileId,
        ?string $calculationRevision = null,
        ?int $payPeriodRevision = null,
    ) {
        $this->calculationRevision = func_num_args() < 3 ? PayrollRun::query()->whereKey($payrollRunId)->value('calculation_revision') : $calculationRevision;
        $this->payPeriodRevision = func_num_args() < 4 ? (int) PayrollRun::query()->whereKey($payrollRunId)->value('pay_period_revision') : $payPeriodRevision;
    }

    public function handle(PayrollComputationService $engine): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $school = School::current();
        if ($school === null) {
            throw new \DomainException('Payroll jobs require an organisation context.');
        }
        DB::transaction(function () use ($school, $engine): void {
            $run = PayrollRun::query()->where('school_id', $school->id)->findOrFail($this->payrollRunId);
            $run = app(LockPayrollRunAction::class)->execute($run);
            if (! isset($this->payPeriodRevision) || $run->status !== PayrollRun::STATUS_COMPUTING || $run->calculation_revision !== ($this->calculationRevision ?? null) || $run->pay_period_revision !== $this->payPeriodRevision || ! $run->isCurrentCalculation()) {
                return;
            }
            $profile = EmployeeProfile::query()->where('school_id', $school->id)->findOrFail($this->employeeProfileId);
            $snapshot = $run->policy_snapshot;
            if ($snapshot !== null) {
                $attributes = $snapshot['employee_results'][(string) $profile->id] ?? throw new \DomainException('Employee is not in the frozen payroll input set.');
                unset($snapshot['employee_results']);
            } else {
                // Legacy computing runs remain recoverable; completed history is
                // protected by the state guard above.
                $attributes = self::snapshotResult($profile, $engine->compute($profile, ($run->payPeriod ?? throw new \DomainException('Payroll period is missing.'))->toPayPeriodInput()));
            }
            Payslip::query()->updateOrCreate(
                ['school_id' => $school->id, 'payroll_run_id' => $run->id, 'employee_profile_id' => $profile->id],
                array_merge($attributes, ['currency' => $run->currency, 'policy_snapshot' => $snapshot, 'computed_at' => now()]),
            );
        });
    }

    /** @return array<string, mixed> */
    public static function snapshotResult(EmployeeProfile $profile, PayrollComputationResult $result): array
    {
        return [
            'lms_staff_id' => $profile->lms_staff_id,
            'gross_pay_centavos' => $result->grossPay->centavos(),
            'total_employee_deductions_centavos' => $result->totalEmployeeDeductions->centavos(),
            'total_employer_contributions_centavos' => $result->totalEmployerContributions->centavos(),
            'net_pay_centavos' => $result->netPay->centavos(),
            'taxable_income_centavos' => $result->taxableIncome->centavos(),
            'audit_lines' => self::serialiseAuditLines($result->auditLines),
            'applied_exemptions' => $profile->exempted_contribution_codes ?? [],
        ];
    }

    /**
     * Flatten PayrollLineItem instances into JSON-storable arrays. The
     * Payslip model's `hydratedAuditLines()` reverses this for the renderer.
     *
     * @param  list<PayrollLineItem>  $lines
     * @return list<array{code: string, label: string, amount: int, bucket: string, meta: array<string, mixed>|null}>
     */
    private static function serialiseAuditLines(array $lines): array
    {
        return array_map(
            fn (PayrollLineItem $line): array => [
                'code' => $line->code,
                'label' => $line->label,
                'amount' => $line->amount->centavos(),
                'bucket' => $line->bucket,
                'meta' => $line->meta,
            ],
            $lines,
        );
    }
}
