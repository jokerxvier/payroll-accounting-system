<?php

declare(strict_types=1);

use App\Support\CurrencyDefinitions;
use App\Support\CurrencyFormatter;
use App\ValueObjects\Money;

it('supports the reviewed two-decimal catalog without a database or locale extension', function (): void {
    foreach (CurrencyDefinitions::all() as $definition) {
        expect($definition['decimal_places'])->toBe(2)
            ->and(CurrencyDefinitions::find($definition['code']))->toBe($definition)
            ->and(Money::fromCentavos(5_900_050, $definition['code'])->toDecimalString())->toBe('59000.50')
            ->and(CurrencyFormatter::format(5_900_000, $definition['code'], 'code', true))->toBe($definition['code'].' 59,000');
    }
});

it('rejects invented, special, fund and non-two-decimal currency codes', function (string $code): void {
    expect(CurrencyDefinitions::supports($code))->toBeFalse()
        ->and(CurrencyDefinitions::find($code))->toBeNull();
    expect(fn () => Money::fromCentavos(100, $code))->toThrow(InvalidArgumentException::class);
})->with(['ABC', 'ZZZ', 'XXX', 'XTS', 'JPY', 'BHD', 'CLF', 'CHE', 'BGN', 'eur']);

it('uses the correct symbol or its own code for added currencies', function (): void {
    expect(CurrencyFormatter::format(5_900_050, 'EUR', 'symbol', true))->toBe('€59,000.50')
        ->and(CurrencyFormatter::format(-100, 'GBP', 'symbol', true))->toBe('-£1')
        ->and(CurrencyFormatter::format(100, 'SAR', 'symbol', true))->toBe('SAR 1')
        ->and(Money::fromCentavos(150, 'EUR')->times(2)->currency())->toBe('EUR');
    expect(fn () => Money::fromCentavos(100, 'EUR')->plus(Money::fromCentavos(100, 'PHP')))
        ->toThrow(InvalidArgumentException::class);
});
