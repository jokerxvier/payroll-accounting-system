<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Models\Pas\PayPeriod;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use App\Services\Payroll\PayPeriodDateRules;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CreatePayPeriodAction
{
    public function __construct(private readonly PayPeriodDateRules $dates) {}

    /** @param array<string, mixed> $data */
    public function execute(array $data): PayPeriod
    {
        $data += ['cutoff_date' => null];
        $school = School::current() ?? throw new DomainException('Pay periods require a current organisation.');

        return DB::transaction(function () use ($school, $data): PayPeriod {
            OrganisationCurrency::lock($school->id);

            return PayPeriod::query()->create($this->dates->validate($data, $school->id) + ['school_id' => $school->id]);
        });
    }
}
