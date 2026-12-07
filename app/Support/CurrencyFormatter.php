<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Pas\School;
use Illuminate\Container\Container;
use InvalidArgumentException;

final class CurrencyFormatter
{
    public const DISPLAYS = ['code', 'symbol', 'hidden'];

    public static function school(): ?School
    {
        $container = Container::getInstance();
        $tenant = $container->bound('currentTenant') ? $container->make('currentTenant') : null;

        return $tenant instanceof School ? $tenant : null;
    }

    public static function code(): string
    {
        $school = self::school();

        return $school === null ? 'PHP' : $school->base_currency;
    }

    public static function display(): string
    {
        $school = self::school();

        return $school === null ? 'code' : $school->currency_display;
    }

    public static function assertSupported(string $currency): void
    {
        if (! CurrencyDefinitions::supports($currency)) {
            throw new InvalidArgumentException('Unsupported currency. Choose a supported two-decimal currency.');
        }
    }

    public static function format(int $minorUnits, ?string $currency = null, ?string $display = null, bool $trimWholeDecimals = false): string
    {
        $currency ??= self::code();
        $display ??= self::display();
        self::assertSupported($currency);
        if (! in_array($display, self::DISPLAYS, true)) {
            throw new InvalidArgumentException('Unsupported currency display.');
        }
        $digits = Centavos::decimal($minorUnits);
        [$whole, $fraction] = explode('.', ltrim($digits, '-'));
        $grouped = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);
        $prefix = match ($display) {
            'hidden' => '',
            'symbol' => self::symbolPrefix($currency),
            default => $currency.' ',
        };

        $decimalSuffix = $trimWholeDecimals && $fraction === '00' ? '' : '.'.$fraction;

        return ($minorUnits < 0 ? '-' : '').$prefix.$grouped.$decimalSuffix;
    }

    private static function symbolPrefix(string $currency): string
    {
        $symbol = CurrencyDefinitions::find($currency)['symbol'] ?? $currency;

        return preg_match('/[A-Za-z0-9]$/', $symbol) === 1 ? $symbol.' ' : $symbol;
    }
}
