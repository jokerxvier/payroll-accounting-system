<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Jobs\Payroll\ComputeEmployeePayslipJob;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use DomainException;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Throwable;

final class GeneratePayrollRunAction
{
    public function __construct(private readonly PreparePayrollRunAction $prepare) {}

    public function execute(PayPeriod $period): PayrollRun
    {
        $school = School::current();
        if ($school === null || $school->id !== (int) $period->school_id) {
            throw new DomainException('Payroll generation requires a period in the current organisation.');
        }

        return DB::transaction(function () use ($school, $period): PayrollRun {
            OrganisationCurrency::lock($school->id);
            $locked = PayPeriod::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($period->id);
            if ($locked->status !== PayPeriod::STATUS_OPEN || $locked->revision !== $period->revision) {
                throw new DomainException('The pay period changed or is not open. Reload before continuing.');
            }
            // Locking reads must observe transitions committed while waiting for the school lock.
            if (PayrollRun::query()->where('school_id', $school->id)->where('pay_period_id', $locked->id)->whereIn('status', [PayrollRun::STATUS_COMPUTING, PayrollRun::STATUS_PENDING_APPROVAL, PayrollRun::STATUS_APPROVED, PayrollRun::STATUS_POSTED])->lockForUpdate()->first(['id']) !== null) {
                throw new DomainException('This pay period is locked by a computing, pending approval, approved or posted payroll run.');
            }

            return $this->prepare->execute($locked);
        });
    }

    public static function dispatch(PayrollRun $run): void
    {
        $revision = $run->calculation_revision;
        $periodRevision = $run->pay_period_revision;
        $employeeIds = array_keys($run->policy_snapshot['employee_results'] ?? []);
        $jobs = array_map(static fn (int|string $id): ComputeEmployeePayslipJob => new ComputeEmployeePayslipJob($run->id, (int) $id, $revision, $periodRevision), $employeeIds);
        try {
            Bus::batch($jobs)->name("payroll-run-{$run->id}")
                ->then(static function (Batch $batch) use ($run, $revision, $periodRevision): void {
                    self::finalize($run, $revision, $periodRevision);
                })
                ->catch(static function (Batch $batch, Throwable $error) use ($run, $revision, $periodRevision): void {
                    self::fail($run, $revision, $periodRevision);
                })->dispatch();
        } catch (Throwable $error) {
            self::fail($run, $revision, $periodRevision);
            report($error);
        }
    }

    public static function finalize(PayrollRun $run, ?string $revision = null, ?int $periodRevision = null): void
    {
        if ($periodRevision === null) {
            return;
        }
        DB::transaction(function () use ($run, $revision, $periodRevision): void {
            $locked = app(LockPayrollRunAction::class)->execute($run);
            if ($locked->status !== PayrollRun::STATUS_COMPUTING || $locked->calculation_revision !== $revision || $locked->pay_period_revision !== $periodRevision || ! $locked->isCurrentCalculation()) {
                return;
            }
            $totals = DB::table('pas_payslips')->where('school_id', $locked->school_id)->where('payroll_run_id', $locked->id)->selectRaw('COUNT(*) as employee_count, COALESCE(SUM(total_employee_deductions_centavos), 0) as ee, COALESCE(SUM(total_employer_contributions_centavos), 0) as er, COALESCE(SUM(net_pay_centavos), 0) as net')->first() ?? throw new DomainException('Payroll totals could not be read.');
            if ((int) ($totals->employee_count ?? 0) !== $locked->total_employees) {
                $locked->forceFill(['status' => PayrollRun::STATUS_DRAFT, 'calculation_error' => 'The calculation is incomplete. Retry payroll calculation.'])->save();

                return;
            }
            $locked->forceFill(['status' => PayrollRun::STATUS_COMPUTED, 'total_employee_deductions_centavos' => (int) $totals->ee, 'total_employer_contributions_centavos' => (int) $totals->er, 'total_net_pay_centavos' => (int) $totals->net, 'computed_at' => now(), 'calculation_error' => null])->save();
        });
    }

    public static function fail(PayrollRun $run, ?string $revision = null, ?int $periodRevision = null): void
    {
        if ($periodRevision === null) {
            return;
        }
        DB::transaction(function () use ($run, $revision, $periodRevision): void {
            $locked = app(LockPayrollRunAction::class)->execute($run);
            if ($locked->status === PayrollRun::STATUS_COMPUTING && $locked->calculation_revision === $revision && $locked->pay_period_revision === $periodRevision && $locked->isCurrentCalculation()) {
                $locked->forceFill(['status' => PayrollRun::STATUS_DRAFT, 'calculation_error' => 'Payroll calculation failed. Retry after resolving the cause.'])->save();
            }
        });
    }
}
