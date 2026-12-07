<?php

declare(strict_types=1);

namespace App\Exports;

use App\Services\Accounting\Reports\AccountingTaxReportService;
use App\Support\Centavos;
use App\Support\SpreadsheetMoneyFormatter;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;

/** @phpstan-import-type TaxRow from AccountingTaxReportService */
final class AccountingTaxReportExport extends StringValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithDrawings, WithEvents, WithTitle
{
    /** @param array<string, mixed> $report */
    public function __construct(
        private readonly array $report,
        private readonly string $schoolName,
        private readonly ?string $logoDataUri,
    ) {}

    /** @return list<list<string>> */
    public function array(): array
    {
        $rows = [
            [$this->schoolName],
            ['Accounting tax report'],
            ['Journal dates: '.$this->report['from'].' to '.$this->report['to']],
            ['Currency: '.$this->report['currency'].' | Recorded tax movement | '.$this->report['totals']['entry_count'].' posted journal entries in the selected period'],
            ['Posted tax-account activity; opening balances excluded. This is not a tax return.'],
            ['Date', 'Journal', 'Reference', 'Activity', 'Tax account', 'Tax type', 'Debit', 'Credit', 'Tax movement'],
        ];
        foreach ($this->report['rows'] as $row) {
            $rows[] = [
                $row['date'], $row['entry_number'], $row['reference'] ?? '',
                ($row['is_reversal'] ? 'Reversal: ' : '').ucfirst(str_replace('_', ' ', $row['source_type'])),
                $row['account_code'].' '.$row['account_name'], ucfirst($row['tax_type']),
                Centavos::decimal($row['debit_centavos']), Centavos::decimal($row['credit_centavos']), Centavos::decimal($row['tax_centavos']),
            ];
        }
        foreach (['output_tax_centavos' => 'Output tax', 'input_tax_centavos' => 'Input tax', 'net_tax_centavos' => 'Net tax movement'] as $key => $label) {
            $rows[] = ['Selected period: '.$label, '', '', '', '', '', '', '', Centavos::decimal($this->report['totals'][$key])];
        }
        $rows[] = [''];
        $rows[] = ['Year to date · '.$this->report['ytd_from'].' to '.$this->report['ytd_to'].' · '.$this->report['ytd_totals']['entry_count'].' posted journal entries'];
        foreach (['output_tax_centavos' => 'Output tax', 'input_tax_centavos' => 'Input tax', 'net_tax_centavos' => 'Net tax movement'] as $key => $label) {
            $rows[] = [$label, '', '', '', '', '', '', '', Centavos::decimal($this->report['ytd_totals'][$key])];
        }
        foreach ($this->report['notes'] as $note) {
            $rows[] = [$note];
        }

        return $rows;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($cell->getRow() >= 7 && in_array($cell->getColumn(), ['G', 'H', 'I'], true) && is_string($value) && preg_match('/^-?\d+\.\d{2}$/D', $value) === 1) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Accounting tax';
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return ['A' => 16, 'B' => 23, 'C' => 24, 'D' => 27, 'E' => 30, 'F' => 13, 'G' => 19, 'H' => 19, 'I' => 22, 'J' => 14];
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $lastPeriodMoneyRow = count($this->report['rows']) + 9;
            $lastMoneyRow = $lastPeriodMoneyRow + 5;
            SpreadsheetMoneyFormatter::apply($sheet, 'G7:I'.$lastMoneyRow);
            $sheet->getStyle('A1:I2')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A6:I6')->getFont()->setBold(true);
            $sheet->getStyle('A'.($lastPeriodMoneyRow - 2).':I'.$lastPeriodMoneyRow)->getFont()->setBold(true);
            $sheet->getStyle('A'.($lastMoneyRow - 2).':I'.$lastMoneyRow)->getFont()->setBold(true);
            $sheet->getStyle('A'.($lastPeriodMoneyRow + 2))->getFont()->setBold(true);
            foreach ([$lastPeriodMoneyRow - 2, $lastPeriodMoneyRow - 1, $lastPeriodMoneyRow, $lastMoneyRow - 2, $lastMoneyRow - 1, $lastMoneyRow] as $row) {
                $sheet->mergeCells('A'.$row.':H'.$row);
            }
            $sheet->freezePane('A7');
            foreach ([1, 2, 3, 4, 5, $lastPeriodMoneyRow + 2, $lastMoneyRow + 1, $lastMoneyRow + 2, $lastMoneyRow + 3] as $row) {
                $sheet->mergeCells('A'.$row.':I'.$row);
                $sheet->getStyle('A'.$row)->getAlignment()->setWrapText(true);
                $sheet->getRowDimension($row)->setRowHeight($row > $lastMoneyRow ? 30 : 24);
            }
        }];
    }

    /** @return list<MemoryDrawing> */
    public function drawings(): array
    {
        if ($this->logoDataUri === null || preg_match('#^data:image/[^;]+;base64,(.+)$#s', $this->logoDataUri, $matches) !== 1) {
            return [];
        }
        $bytes = base64_decode($matches[1], true);
        $image = $bytes === false ? false : @imagecreatefromstring($bytes);
        if ($image === false) {
            return [];
        }
        $drawing = new MemoryDrawing;
        $drawing->setName('School logo')->setDescription('School logo');
        $drawing->setImageResource($image)->setRenderingFunction(MemoryDrawing::RENDERING_PNG)->setMimeType(MemoryDrawing::MIMETYPE_PNG);
        $drawing->setHeight(64)->setCoordinates('J1');

        return [$drawing];
    }
}
