<?php

declare(strict_types=1);

namespace App\Exports;

use App\Services\Payroll\PayrollTaxReport;
use App\Support\Centavos;
use App\Support\SpreadsheetMoneyFormatter;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** @phpstan-import-type TaxReport from PayrollTaxReport
 * @phpstan-import-type TaxTotals from PayrollTaxReport
 */
final class PayrollTaxReportExport extends DefaultValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithStyles, WithTitle
{
    /** @param TaxReport $report */
    public function __construct(private readonly array $report, private readonly string $schoolName, private readonly CarbonImmutable $from, private readonly CarbonImmutable $to) {}

    /** @return list<list<string|int>> */
    public function array(): array
    {
        $rows = [
            ['Payroll tax report'], [$this->schoolName.' · Currency: '.$this->report['currency']],
            ['Approved and posted payroll, by pay-period end date. Stored BIR withholding amounts.'],
            ['Employee deductions and school-paid tax are shown separately.'], [''],
        ];
        foreach (['period', 'ytd'] as $section) {
            $from = $section === 'period' ? $this->from->toDateString() : $this->report['ytd_from'];
            $to = $section === 'period' ? $this->to->toDateString() : $this->report['ytd_to'];
            $rows[] = [($section === 'period' ? 'Selected period' : 'Year to date').' · '.$from.' to '.$to];
            $rows[] = ['Employee ID', 'Employee', 'Staff no.', 'Payslips', 'Gross pay', 'Taxable income', 'Employee tax', 'Employer-paid tax', 'Total tax'];
            foreach ($this->report['rows'] as $row) {
                $rows[] = [(string) $row['lms_staff_id'], $row['full_name'], $row['staff_no'] ?? '', ...$this->amounts($row[$section])];
            }
            $rows[] = ['TOTAL', '', '', ...$this->amounts($this->report[$section === 'period' ? 'totals' : 'ytd_totals'])];
            $rows[] = [''];
        }

        return $rows;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['D', 'E', 'F', 'G', 'H', 'I'], true) && is_numeric($value)) {
            return parent::bindValue($cell, $value);
        }
        $cell->setValueExplicit((string) ($value ?? ''), DataType::TYPE_STRING);

        return true;
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $count = count($this->report['rows']);
        foreach ([1, 2, 3, 4, 6, $count + 10] as $row) {
            $sheet->mergeCells('A'.$row.':I'.$row);
        }
        $sheet->getStyle('A1:I'.$sheet->getHighestDataRow())->getAlignment()->setWrapText(true)->setVertical('top');
        $sheet->getStyle('D7:I'.$sheet->getHighestDataRow())->getAlignment()->setHorizontal('right');
        SpreadsheetMoneyFormatter::apply($sheet, 'E8:I'.$sheet->getHighestDataRow());
        $sheet->freezePane('D8');
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);

        return [1 => ['font' => ['bold' => true, 'size' => 16]], 6 => ['font' => ['bold' => true]],
            7 => ['font' => ['bold' => true]], $count + 8 => ['font' => ['bold' => true]],
            $count + 10 => ['font' => ['bold' => true]], $count + 11 => ['font' => ['bold' => true]],
            2 * $count + 12 => ['font' => ['bold' => true]]];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 28, 'C' => 14, 'D' => 12, 'E' => 18, 'F' => 18, 'G' => 18, 'H' => 18, 'I' => 18];
    }

    public function title(): string
    {
        return 'Payroll tax ('.$this->report['currency'].')';
    }

    /** @param TaxTotals $totals
     * @return list<int|string>
     */
    private function amounts(array $totals): array
    {
        return [$totals['payslip_count'], Centavos::decimal($totals['gross_pay_centavos']),
            Centavos::decimal($totals['taxable_income_centavos']), Centavos::decimal($totals['employee_tax_centavos']),
            Centavos::decimal($totals['employer_tax_centavos']), Centavos::decimal($totals['total_tax_centavos'])];
    }
}
