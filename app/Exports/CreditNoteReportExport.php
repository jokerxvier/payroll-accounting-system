<?php

declare(strict_types=1);

namespace App\Exports;

use App\Services\Accounting\Reports\CreditNoteReport;
use App\Services\Accounting\Reports\CreditNoteReportFilters;
use App\Support\Centavos;
use App\Support\SpreadsheetMoneyFormatter;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * The credit note report as xlsx or csv.
 *
 * Every cell is text except the money columns, so a reason typed as
 * `=SUM(...)` arrives exactly as it was keyed.
 *
 * @phpstan-import-type CreditNoteReportRow from CreditNoteReport
 * @phpstan-import-type CreditNoteReportTotal from CreditNoteReport
 */
final class CreditNoteReportExport extends StringValueBinder implements FromArray, WithColumnWidths, WithCustomCsvSettings, WithCustomValueBinder, WithEvents, WithTitle
{
    /** The column headings sit under four lines saying what the file is. */
    private const HEADING_ROW = 6;

    private const MONEY_COLUMNS = ['G', 'H', 'I', 'J', 'K'];

    /**
     * @param  list<CreditNoteReportRow>  $rows
     * @param  list<CreditNoteReportTotal>  $totals
     */
    public function __construct(
        private readonly CreditNoteReportFilters $filters,
        private readonly array $rows,
        private readonly array $totals,
        private readonly string $schoolName,
        private readonly string $currency,
        private readonly bool $forCsv = false,
    ) {}

    /** @return list<list<string>> */
    public function array(): array
    {
        $sheet = [
            [$this->schoolName],
            ['Credit note report'],
            ['Issue dates: '.$this->filters->periodLabel().' | Currency: '.$this->currency],
            [$this->filters->filterLabel().' | Credit notes: '.count($this->rows).' | Applied and unapplied amounts are current'],
            [''],
            ['Date', 'Credit note', 'Customer', 'Original invoice', 'Reason', 'Status', 'Net', 'Tax', 'Total', 'Applied', 'Unapplied'],
        ];

        foreach ($this->rows as $row) {
            $sheet[] = [
                $row['issue_date'],
                $row['number'],
                $row['customer'],
                $row['invoice_number'] ?? '',
                $row['reason'],
                CreditNoteReportFilters::STATUS_LABELS[$row['status']] ?? $row['status'],
                ...$this->money($row),
            ];
        }

        foreach ($this->totals as $total) {
            $label = strtolower(CreditNoteReportFilters::STATUS_LABELS[$total['status']] ?? $total['status']);
            $sheet[] = ['Total '.$label.' ('.$total['count'].')', '', '', '', '', '', ...$this->money($total)];
        }

        return $sheet;
    }

    /**
     * @param  CreditNoteReportRow|CreditNoteReportTotal  $figures
     * @return list<string>
     */
    private function money(array $figures): array
    {
        return [
            Centavos::decimal($figures['net_centavos']),
            Centavos::decimal($figures['tax_centavos']),
            Centavos::decimal($figures['total_centavos']),
            Centavos::decimal($figures['applied_centavos']),
            Centavos::decimal($figures['unapplied_centavos']),
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($cell->getRow() > self::HEADING_ROW && in_array($cell->getColumn(), self::MONEY_COLUMNS, true) && is_string($value) && preg_match('/^-?\d+\.\d{2}$/D', $value) === 1) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Credit notes';
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return ['A' => 20, 'B' => 20, 'C' => 32, 'D' => 20, 'E' => 40, 'F' => 12, 'G' => 18, 'H' => 18, 'I' => 18, 'J' => 18, 'K' => 18];
    }

    /**
     * Without the byte-order mark Excel opens a CSV in the system code page
     * and mangles names such as Muñoz.
     *
     * @return array<string, bool>
     */
    public function getCsvSettings(): array
    {
        return ['use_bom' => true];
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $firstTotal = self::HEADING_ROW + count($this->rows) + 1;
            $lastRow = $firstTotal + count($this->totals) - 1;

            $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A'.self::HEADING_ROW.':K'.self::HEADING_ROW)->getFont()->setBold(true);
            $sheet->getStyle('G'.self::HEADING_ROW.':K'.self::HEADING_ROW)->getAlignment()->setHorizontal('right');
            $sheet->freezePane('A'.(self::HEADING_ROW + 1));

            if ($lastRow > self::HEADING_ROW) {
                // A CSV is written from the *displayed* value, so thousands
                // separators would reach the file and stop it reading as numbers.
                $money = 'G'.(self::HEADING_ROW + 1).':K'.$lastRow;
                $this->forCsv
                    ? $sheet->getStyle($money)->getNumberFormat()->setFormatCode('0.00')
                    : SpreadsheetMoneyFormatter::apply($sheet, $money);
                $sheet->getStyle('E'.(self::HEADING_ROW + 1).':E'.$lastRow)->getAlignment()->setWrapText(true);
                $sheet->getStyle('A'.$firstTotal.':K'.$lastRow)->getFont()->setBold(true);
            }
        }];
    }
}
