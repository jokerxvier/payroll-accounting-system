<?php

declare(strict_types=1);

use App\Actions\Currencies\CreateCurrency;
use App\Models\Pas\School;
use Carbon\CarbonImmutable;

it('formats payroll PDF details, totals, cumulative amounts and year to date', function (string $report, string $currency, string $display, string $prefix): void {
    if ($currency === 'EUR') {
        app(CreateCurrency::class)->execute('EUR', true);
    }
    School::current()->update(['base_currency' => $currency, 'currency_display' => $display]);
    $row = [
        'run_id' => 1, 'status' => 'posted', 'employee_count' => 1,
        'pay_period_code' => '2026-05', 'pay_period_start' => '2026-05-01', 'pay_period_end' => '2026-05-31',
        'gross_pay_centavos' => 5_900_000, 'total_employee_deductions_centavos' => 572_050,
        'total_employer_contributions_centavos' => 0, 'total_net_pay_centavos' => 5_327_950,
        'net_pay_centavos' => 5_327_950, 'cumulative_gross_centavos' => 5_900_000,
        'cumulative_deductions_centavos' => 572_050, 'cumulative_net_centavos' => 5_327_950,
    ];
    $totals = [
        'employee_count' => 1, 'payslip_count' => 1, 'gross_pay_centavos' => 5_900_000,
        'total_employee_deductions_centavos' => 572_050, 'total_employer_contributions_centavos' => 0,
        'total_net_pay_centavos' => 5_327_950,
    ];
    $view = $this->view('reports.'.$report.'-pdf', [
        'rows' => [$row], 'totals' => $totals, 'ytdByYear' => [['year' => 2026] + $totals],
        'employee' => ['full_name' => 'Sample Employee'], 'generatedAt' => CarbonImmutable::parse('2026-05-31 12:00:00'),
        'from' => CarbonImmutable::parse('2026-05-01'), 'to' => CarbonImmutable::parse('2026-05-31'),
    ]);
    $view->assertSee('Currency: '.$currency)->assertDontSee('59,000.00');
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.(string) $view);
    $xpath = new DOMXPath($document);
    $cells = static function (string $query) use ($xpath): array {
        $values = [];
        foreach ($xpath->query($query) as $node) {
            $value = trim($node->textContent);
            if ($value !== '') {
                $values[] = $value;
            }
        }

        return $values;
    };
    $gross = $prefix.'59,000';
    $deductions = $prefix.'5,720.50';
    $net = $prefix.'53,279.50';
    $zero = $prefix.'0';
    if ($report === 'payroll-summary') {
        expect($cells('//table[1]/tbody/tr/td[@class="amount"]'))->toBe([$gross, $deductions, $zero, $net])
            ->and($cells('//table[1]/tfoot/tr/th[@class="amount"]'))->toBe(['1', $gross, $deductions, $zero, $net]);
    } else {
        expect($cells('//table[1]/tbody/tr/td[@class="amount"]'))->toBe([$gross, $deductions, $net, $gross, $deductions, $net])
            ->and($cells('//table[1]/tfoot/tr/th[@class="amount"]'))->toBe([$gross, $deductions, $net])
            ->and($cells('//table[2]/tbody/tr/td[@class="amount"]'))->toBe([$gross, $deductions, $zero, $net]);
    }
})->with(['payroll-summary', 'employee-history'])->with([
    'peso code' => ['PHP', 'code', 'PHP '],
    'peso symbol' => ['PHP', 'symbol', '₱'],
    'dirham symbol' => ['AED', 'symbol', 'AED '],
    'dollar symbol' => ['USD', 'symbol', '$'],
    'hidden currency' => ['USD', 'hidden', ''],
    'added euro code' => ['EUR', 'code', 'EUR '],
    'added euro symbol' => ['EUR', 'symbol', '€'],
]);
