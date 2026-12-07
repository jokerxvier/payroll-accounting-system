<?php

declare(strict_types=1);

namespace App\Exports;

use App\Support\Centavos;
use App\Support\CurrencyFormatter;
use App\Support\SpreadsheetMoneyFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Excel-rendered version of the payroll summary report (Phase 4 W13).
 * Same row shape as the Inertia page; centavos are converted to pesos
 * with decimals displayed only when the amount has actual centavos.
 *
 * @phpstan-type SummaryRow array{
 *     run_id: int,
 *     status: string,
 *     pay_period_code: string|null,
 *     pay_period_start: string|null,
 *     pay_period_end: string|null,
 *     employee_count: int,
 *     gross_pay_centavos: int,
 *     total_employee_deductions_centavos: int,
 *     total_employer_contributions_centavos: int,
 *     total_net_pay_centavos: int
 * }
 */
final class PayrollSummaryReportExport implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithProperties, WithTitle
{
    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(
        private readonly array $rows,
        private readonly CarbonImmutable $from,
        private readonly CarbonImmutable $to,
        private readonly bool $formatAmounts = true,
    ) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            sprintf(
                'Payroll summary · %s → %s · Currency: '.CurrencyFormatter::code(),
                $this->from->toDateString(),
                $this->to->toDateString(),
            ),
        ];
    }

    public function collection(): Collection
    {
        $header = [
            'Run ID',
            'Status',
            'Period',
            'Period Start',
            'Period End',
            'Employees',
            'Gross Pay',
            'Employee Deductions',
            'Employer Contributions',
            'Net Pay',
        ];

        $rows = collect($this->rows)->map(fn (array $r): array => [
            $r['run_id'],
            $r['status'],
            $r['pay_period_code'] ?? '',
            $r['pay_period_start'] ?? '',
            $r['pay_period_end'] ?? '',
            $r['employee_count'],
            Centavos::decimal($r['gross_pay_centavos']),
            Centavos::decimal($r['total_employee_deductions_centavos']),
            Centavos::decimal($r['total_employer_contributions_centavos']),
            Centavos::decimal($r['total_net_pay_centavos']),
        ]);

        // Spacer + totals row at the bottom.
        $totals = [
            'TOTAL',
            '',
            '',
            '',
            '',
            collect($this->rows)->sum('employee_count'),
            Centavos::decimal(collect($this->rows)->sum('gross_pay_centavos')),
            Centavos::decimal(collect($this->rows)->sum('total_employee_deductions_centavos')),
            Centavos::decimal(collect($this->rows)->sum('total_employer_contributions_centavos')),
            Centavos::decimal(collect($this->rows)->sum('total_net_pay_centavos')),
        ];

        return collect([$header])
            ->concat($rows)
            ->push([])
            ->push($totals);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                if (! $this->formatAmounts) {
                    return;
                }

                $sheet = $event->sheet->getDelegate();
                SpreadsheetMoneyFormatter::apply($sheet, 'G3:J'.$sheet->getHighestDataRow());
            },
        ];
    }

    /** @return array<string, string> */
    public function properties(): array
    {
        return ['description' => 'Currency: '.CurrencyFormatter::code().'. Amounts are in major currency units.'];
    }

    public function title(): string
    {
        return 'Amounts ('.CurrencyFormatter::code().')';
    }
}
