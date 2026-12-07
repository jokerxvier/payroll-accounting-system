<?php

declare(strict_types=1);

namespace App\Actions\Currencies;

use App\Models\Pas\Currency;
use App\Repositories\Contracts\CurrencyRepositoryInterface;
use App\Services\OrganisationCurrency;
use App\Support\CurrencyDefinitions;
use App\Support\CurrencyFormatter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class CreateCurrency
{
    public function __construct(private CurrencyRepositoryInterface $currencies) {}

    public function execute(string $code, bool $enabled): Currency
    {
        $definition = CurrencyDefinitions::find($code);

        if ($definition === null || $definition['decimal_places'] !== 2) {
            throw ValidationException::withMessages(['code' => 'Choose a supported currency with two decimal places.']);
        }

        try {
            return DB::transaction(function () use ($definition, $enabled): Currency {
                $auditSchool = CurrencyFormatter::school();
                if ($auditSchool !== null) {
                    OrganisationCurrency::lock($auditSchool->id);
                }

                if ($this->currencies->findByCode($definition['code']) !== null) {
                    throw ValidationException::withMessages(['code' => 'This currency has already been added.']);
                }

                return $this->currencies->create([...$definition, 'is_enabled' => $enabled]);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'This currency has already been added.']);
        }
    }
}
