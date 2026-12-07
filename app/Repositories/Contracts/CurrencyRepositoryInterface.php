<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Pas\Currency;
use Illuminate\Database\Eloquent\Collection;

interface CurrencyRepositoryInterface
{
    /** @return Collection<int, Currency> */
    public function all(bool $withSchoolCounts = false): Collection;

    public function findByCode(string $code): ?Currency;

    public function findByCodeForUpdate(string $code): ?Currency;

    public function findForUpdate(int $id): Currency;

    /** @param array{code: string, name: string, symbol: string, decimal_places: int, is_enabled: bool} $attributes */
    public function create(array $attributes): Currency;

    public function setEnabled(Currency $currency, bool $enabled): Currency;
}
