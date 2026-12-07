<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Lms\Staff;
use App\Models\Pas\Payslip;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

interface PayrollTaxReportRepositoryInterface
{
    /** @return LazyCollection<int, Payslip> */
    public function payslips(int $schoolId, CarbonImmutable $from, CarbonImmutable $to): LazyCollection;

    /** @param list<int> $profileIds
     * @return Collection<int, Staff>
     */
    public function staff(int $schoolId, array $profileIds): Collection;
}
