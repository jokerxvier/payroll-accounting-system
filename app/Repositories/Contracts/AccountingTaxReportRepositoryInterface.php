<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;
use stdClass;

interface AccountingTaxReportRepositoryInterface
{
    /** @return LengthAwarePaginator<int, stdClass> */
    public function paginate(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to, int $perPage): LengthAwarePaginator;

    /** @return LazyCollection<int, stdClass> */
    public function all(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to): LazyCollection;

    public function totals(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to): stdClass;
}
