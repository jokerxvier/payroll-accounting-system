<?php

declare(strict_types=1);

namespace App\Services\Statutory;

/** Official business-employer schedule; EC is additional to the 15% SS/MPF share. */
final class Sss2025Schedule
{
    public const SOURCE = 'https://www.sss.gov.ph/wp-content/uploads/2024/12/2025-SSS-Contribution-Table-rev.pdf';

    public const LEGACY_NOTES = 'SSS Circular 2024-006 (RA 11199); 14% rate (5% EE / 9% ER) effective January 2025. EC premium: PHP 10 for MSC <= PHP 14,500, PHP 30 above.';

    public const NOTES = 'SSS Circular 2024-006; 15% rate (5% EE / 10% ER) effective January 2025, plus EC. Source: '.self::SOURCE;

    /** @return list<array{lower: int, upper: ?int, contribution_base: int, employee_share: int, employer_share: int, employer_aux_share: int, employee_aux_share: int}> */
    public static function bands(bool $legacy = false): array
    {
        $bands = [];
        for ($msc = 500_000; $msc <= 3_500_000; $msc += 50_000) {
            $bands[] = [
                'lower' => $msc === 500_000 ? 0 : $msc - 25_000,
                'upper' => $msc === 3_500_000 ? null : $msc + 25_000,
                'contribution_base' => $msc,
                'employee_share' => intdiv($msc * 500, 10_000),
                'employer_share' => intdiv($msc * ($legacy ? 900 : 1000), 10_000),
                'employer_aux_share' => $msc <= 1_450_000 ? 1_000 : 3_000,
                'employee_aux_share' => 0,
            ];
        }

        return $bands;
    }
}
