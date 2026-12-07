<?php

declare(strict_types=1);

namespace App\Support;

use App\ValueObjects\Money;
use InvalidArgumentException;

final class EmployeeSalaryTemplate
{
    public const VERSION = '2';

    /** Unlabelled legacy centavo files are PHP only. */
    public const CURRENCY = 'PHP';

    public const MAX_CENTAVOS = 999_999_999_999;

    public static function parseSalary(mixed $value, bool $legacy = false): int
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw new InvalidArgumentException('Salary must be a number.');
        }

        $text = trim((string) $value);
        $pattern = $legacy
            ? '/\A\d+\z/'
            : '/\A(?:\d+|[1-9]\d{0,2}(?:,\d{3})+)(?:\.\d{1,2})?\z/';

        if (preg_match($pattern, $text) !== 1) {
            throw new InvalidArgumentException($legacy
                ? 'basic_salary_centavos must be a non-negative whole number of centavos.'
                : 'basic_salary must be a non-negative amount with up to two decimal places (for example 59,000.50).');
        }

        $parts = explode('.', str_replace(',', '', $text), 2);
        $whole = ltrim($parts[0], '0');
        $fraction = str_pad($parts[1] ?? '', 2, '0');
        $digits = ltrim($legacy ? $whole : $whole.$fraction, '0');
        $maximum = (string) self::MAX_CENTAVOS;

        if (strlen($digits) > strlen($maximum)
            || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            throw new InvalidArgumentException('Salary exceeds the supported maximum of 9,999,999,999.99.');
        }

        return $legacy
            ? (int) $digits
            : Money::fromDecimalString(($whole === '' ? '0' : $whole).'.'.$fraction)->centavos();
    }
}
