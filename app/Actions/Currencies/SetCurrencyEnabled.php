<?php

declare(strict_types=1);

namespace App\Actions\Currencies;

use App\Models\Pas\Currency;
use App\Repositories\Contracts\CurrencyRepositoryInterface;
use App\Services\OrganisationCurrency;
use App\Support\CurrencyFormatter;
use Illuminate\Support\Facades\DB;

final readonly class SetCurrencyEnabled
{
    public function __construct(private CurrencyRepositoryInterface $currencies) {}

    public function execute(Currency $currency, bool $enabled): Currency
    {
        return DB::transaction(function () use ($currency, $enabled): Currency {
            $auditSchool = CurrencyFormatter::school();
            if ($auditSchool !== null) {
                OrganisationCurrency::lock($auditSchool->id);
            }

            $locked = $this->currencies->findForUpdate($currency->id);

            return $this->currencies->setEnabled($locked, $enabled);
        }, attempts: 3);
    }
}
