<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Pas\Currency;
use App\Repositories\Contracts\CurrencyRepositoryInterface;
use App\Support\CurrencyDefinitions;
use Illuminate\Validation\ValidationException;

final readonly class CurrencyService
{
    public function __construct(private CurrencyRepositoryInterface $currencies) {}

    /** @return list<string> */
    public function enabledCodes(): array
    {
        return array_values($this->currencies->all()
            ->filter(static fn (Currency $currency): bool => $currency->is_enabled)
            ->map(static fn (Currency $currency): string => $currency->code)->all());
    }

    /** Called inside the school write transaction to serialize selection against disabling. */
    public function assertEnabledForSelection(string $code): void
    {
        $currency = $this->currencies->findByCodeForUpdate($code);

        if ($currency === null || ! $currency->is_enabled) {
            throw ValidationException::withMessages(['base_currency' => 'Choose an enabled currency.']);
        }
    }

    /** @return list<array{code: string, name: string, symbol: string, decimal_places: int, is_enabled: bool}> */
    public function selectionOptions(): array
    {
        return array_values($this->currencies->all()->map(fn (Currency $currency): array => $this->option($currency))->all());
    }

    /** @return list<array{id: int, code: string, name: string, symbol: string, decimal_places: int, is_enabled: bool, schools_count: int}> */
    public function catalog(): array
    {
        return array_values($this->currencies->all(withSchoolCounts: true)->map(fn (Currency $currency): array => [
            'id' => $currency->id,
            ...$this->option($currency),
            'schools_count' => $currency->schools_count ?? 0,
        ])->all());
    }

    /** @return list<array{code: string, name: string, symbol: string, decimal_places: int}> */
    public function availableCurrencies(): array
    {
        $registered = $this->currencies->all()->pluck('code')->all();

        return array_values(array_filter(
            CurrencyDefinitions::all(),
            static fn (array $currency): bool => ! in_array($currency['code'], $registered, true),
        ));
    }

    /** @return array{code: string, name: string, symbol: string, decimal_places: int, is_enabled: bool} */
    private function option(Currency $currency): array
    {
        return [
            'code' => $currency->code,
            'name' => $currency->name,
            'symbol' => $currency->symbol,
            'decimal_places' => $currency->decimal_places,
            'is_enabled' => $currency->is_enabled,
        ];
    }
}
