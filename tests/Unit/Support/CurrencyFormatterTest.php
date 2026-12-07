<?php

declare(strict_types=1);

use App\Support\CurrencyFormatter;

it('omits only zero decimal components when requested', function (int $amount, string $currency, string $display, string $expected): void {
    expect(CurrencyFormatter::format($amount, $currency, $display, trimWholeDecimals: true))->toBe($expected);
})->with([
    'whole pesos' => [5_900_000, 'PHP', 'code', 'PHP 59,000'],
    'peso symbol' => [5_900_000, 'PHP', 'symbol', '₱59,000'],
    'actual centavos' => [5_900_050, 'PHP', 'code', 'PHP 59,000.50'],
    'small fraction' => [5, 'PHP', 'hidden', '0.05'],
    'zero' => [0, 'AED', 'code', 'AED 0'],
    'negative whole' => [-5_900_000, 'AED', 'symbol', '-AED 59,000'],
    'negative fraction' => [-5_900_050, 'USD', 'symbol', '-$59,000.50'],
    'dollar whole' => [5_900_000, 'USD', 'symbol', '$59,000'],
    'no currency prefix' => [5_900_000, 'USD', 'hidden', '59,000'],
    'maximum salary' => [999_999_999_999, 'PHP', 'code', 'PHP 9,999,999,999.99'],
]);

it('retains two decimal places by default for existing callers', function (): void {
    expect(CurrencyFormatter::format(5_900_000, 'PHP', 'code'))->toBe('PHP 59,000.00')
        ->and(CurrencyFormatter::format(0, 'USD', 'symbol'))->toBe('$0.00')
        ->and(CurrencyFormatter::format(-100, 'AED', 'hidden'))->toBe('-1.00');
});
