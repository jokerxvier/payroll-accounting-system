<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Lms\Staff;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Repositories\Contracts\PayrollTaxReportRepositoryInterface;
use App\Support\DayBoundary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

final class EloquentPayrollTaxReportRepository implements PayrollTaxReportRepositoryInterface
{
    public function payslips(int $schoolId, CarbonImmutable $from, CarbonImmutable $to): LazyCollection
    {
        return Payslip::query()
            ->where('school_id', $schoolId)
            ->whereHas('employeeProfile', fn ($q) => $q->where('school_id', $schoolId)
                ->whereColumn('pas_employee_profiles.lms_staff_id', 'pas_payslips.lms_staff_id'))
            ->whereHas('payrollRun', fn ($q) => $q->where('school_id', $schoolId)
                ->whereIn('status', [PayrollRun::STATUS_APPROVED, PayrollRun::STATUS_POSTED])
                ->whereHas('payPeriod', fn ($period) => $period->where('school_id', $schoolId)
                    ->where('end_date', '>=', DayBoundary::start($from))
                    ->where('end_date', '<=', DayBoundary::end($to))))
            ->with('payrollRun.payPeriod')
            ->lazyById(250);
    }

    public function staff(int $schoolId, array $profileIds): Collection
    {
        $ids = EmployeeProfile::query()->where('school_id', $schoolId)
            ->whereIn('id', $profileIds)->pluck('lms_staff_id');

        return Staff::query()->whereIn('id', $ids)->get(['id', 'full_name', 'staff_no'])->keyBy('id');
    }
}
