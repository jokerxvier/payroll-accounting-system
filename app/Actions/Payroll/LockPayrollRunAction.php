<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use DomainException;
use Illuminate\Support\Facades\DB;

final class LockPayrollRunAction
{
    public function execute(PayrollRun $run): PayrollRun
    {
        $school = School::current();
        if ($school === null || $school->id !== (int) $run->school_id || DB::transactionLevel() === 0) {
            throw new DomainException('Payroll changes require a transaction in the current organisation.');
        }
        OrganisationCurrency::lock($school->id);
        $period = PayPeriod::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($run->pay_period_id);
        $locked = PayrollRun::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($run->id);
        if ($locked->pay_period_id !== $period->id) {
            throw new DomainException('The payroll period changed. Reload before continuing.');
        }
        $locked->setRelation('payPeriod', $period);

        return $locked;
    }

    public function assertUnchanged(PayrollRun $requested, PayrollRun $locked): void
    {
        if ($requested->calculation_revision !== $locked->calculation_revision || $requested->pay_period_revision !== $locked->pay_period_revision) {
            throw new DomainException('The payroll calculation changed. Reload before continuing.');
        }
    }
}
