<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Pas\Currency;
use App\Repositories\Contracts\CurrencyRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

final class EloquentCurrencyRepository implements CurrencyRepositoryInterface
{
    public function all(bool $withSchoolCounts = false): Collection
    {
        $query = Currency::query()->orderBy('code');

        if ($withSchoolCounts) {
            $query->withCount('schools');
        }

        return $query->get();
    }

    public function findByCode(string $code): ?Currency
    {
        return Currency::query()->where('code', $code)->first();
    }

    public function findByCodeForUpdate(string $code): ?Currency
    {
        return Currency::query()->where('code', $code)->lockForUpdate()->first();
    }

    public function findForUpdate(int $id): Currency
    {
        return Currency::query()->lockForUpdate()->findOrFail($id);
    }

    public function create(array $attributes): Currency
    {
        return Currency::query()->create($attributes);
    }

    public function setEnabled(Currency $currency, bool $enabled): Currency
    {
        $currency->update(['is_enabled' => $enabled]);

        return $currency;
    }
}
