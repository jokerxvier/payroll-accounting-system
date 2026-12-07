<?php

declare(strict_types=1);

namespace App\Exports;

use App\Support\Centavos;
use App\Support\CurrencyFormatter;
use App\Support\SpreadsheetMoneyFormatter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Phase 4 W13 Stage B — Excel render of one employee's payslip timeline.
 * Same row shape the Inertia page consumes; cumulative totals are
 * recomputed from the input rows so the spreadsheet matches the screen.
 */
final class EmployeeHistoryReportExport implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithProperties, WithTitle
{
    /**
     * @param  array<string, mixed>|null  $employee
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, int>>  $ytdByYear
     */
    public function __construct(
        private readonly ?array $employee,
        private readonly array $rows,
        private readonly array $ytdByYear = [],
        private readonly bool $formatAmounts = true,
    ) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        $name = $this->employee['full_name']
            ?? sprintf('Staff #%d', $this->employee['lms_staff_id'] ?? 0);

        return [sprintf('Employee history · %s · Currency: %s', $name, CurrencyFormatter::code())];
    }

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        $columnHeader = [
            'Period',
            'Period Start',
            'Period End',
            'Computed',
            'Gross Pay',
            'Employee Deductions',
            'Net Pay',
            'Cumulative Gross',
            'Cumulative Deductions',
            'Cumulative Net',
        ];

        $body = collect($this->rows)->map(fn (array $r): array => [
            $r['pay_period_code'] ?? '',
            $r['pay_period_start'] ?? '',
            $r['pay_period_end'] ?? '',
            $r['computed_at'] ?? '',
            Centavos::decimal($r['gross_pay_centavos']),
            Centavos::decimal($r['total_employee_deductions_centavos']),
            Centavos::decimal($r['net_pay_centavos']),
            Centavos::decimal($r['cumulative_gross_centavos']),
            Centavos::decimal($r['cumulative_deductions_centavos']),
            Centavos::decimal($r['cumulative_net_centavos']),
        ]);

        /** @var Collection<int, array<int, mixed>> $output */
        $output = collect([$columnHeader])->concat($body);

        // YTD section (Phase 4 W13 Stage C). Groups the same payslips by
        // calendar year for groundwork toward year-end annualization.
        if (count($this->ytdByYear) > 0) {
            $output = $output
                ->push([])
                ->push(['YEAR-TO-DATE'])
                ->push([
                    'Year',
                    'Payslips',
                    'Gross Pay',
                    'Employee Deductions',
                    'Employer Contributions',
                    'Net Pay',
                ]);

            foreach ($this->ytdByYear as $yearTotals) {
                $output = $output->push([
                    $yearTotals['year'],
                    $yearTotals['payslip_count'],
                    Centavos::decimal($yearTotals['gross_pay_centavos']),
                    Centavos::decimal($yearTotals['total_employee_deductions_centavos']),
                    Centavos::decimal($yearTotals['total_employer_contributions_centavos']),
                    Centavos::decimal($yearTotals['total_net_pay_centavos']),
                ]);
            }
        }

        return $output;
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
                $lastHistoryRow = count($this->rows) + 2;
                if ($this->rows !== []) {
                    SpreadsheetMoneyFormatter::apply($sheet, 'E3:J'.$lastHistoryRow);
                }

                if ($this->ytdByYear !== []) {
                    $firstYearRow = $lastHistoryRow + 3;
                    SpreadsheetMoneyFormatter::apply($sheet, 'C'.$firstYearRow.':F'.$sheet->getHighestDataRow());
                }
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
