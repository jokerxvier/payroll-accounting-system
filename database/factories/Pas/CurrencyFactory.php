<?php

declare(strict_types=1);

namespace Database\Factories\Pas;

use App\Models\Pas\Currency;
use App\Support\CurrencyDefinitions;
use Illuminate\Database\Eloquent\Factories\Factory;
use InvalidArgumentException;

/** @extends Factory<Currency> */
final class CurrencyFactory extends Factory
{
    protected $model = Currency::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [...$this->definitionFor('EUR'), 'is_enabled' => true];
    }

    public function disabled(): self
    {
        return $this->state(fn (): array => ['is_enabled' => false]);
    }

    public function code(string $code): self
    {
        return $this->state(fn (): array => $this->definitionFor($code));
    }

    /** @return array{code: string, name: string, symbol: string, decimal_places: int} */
    private function definitionFor(string $code): array
    {
        return CurrencyDefinitions::find($code) ?? throw new InvalidArgumentException('Unsupported currency code.');
    }
}
