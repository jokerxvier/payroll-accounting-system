<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Pas\Payment;
use App\Services\Accounting\PaymentRegister;
use App\Services\Accounting\PaymentRegisterFilters;
use App\Support\Centavos;
use App\Support\SpreadsheetMoneyFormatter;
use Illuminate\Support\Collection;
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
 * The receipts or payments-out register as xlsx or csv.
 *
 * Every cell is text except the money columns, so a reference typed as
 * `=SUM(...)` or `000123` arrives exactly as it was keyed.
 *
 * @phpstan-import-type RegisterTotal from PaymentRegister
 */
final class PaymentRegisterExport extends StringValueBinder implements FromArray, WithColumnWidths, WithCustomCsvSettings, WithCustomValueBinder, WithEvents, WithTitle
{
    /** The column headings sit under four lines saying what the file is. */
    private const HEADING_ROW = 6;

    /**
     * @param  Collection<int, Payment>  $payments
     * @param  list<RegisterTotal>  $totals
     */
    public function __construct(
        private readonly PaymentRegisterFilters $filters,
        private readonly Collection $payments,
        private readonly array $totals,
        private readonly string $schoolName,
        private readonly string $currency,
        private readonly bool $forCsv = false,
    ) {}

    /** @return list<list<string>> */
    public function array(): array
    {
        $rows = [
            [$this->schoolName],
            [$this->filters->title()],
            ['Period: '.$this->filters->periodLabel().' | Currency: '.$this->currency],
            [$this->filters->filterLabel().' | Payments: '.$this->payments->count()],
            [''],
            ['Date', 'Reference', $this->filters->isReceipts() ? 'From' : 'To', 'Account', 'Method', 'Amount', 'Unapplied', 'Status', 'Ledger entry'],
        ];

        foreach ($this->payments as $payment) {
            $rows[] = [
                $payment->payment_date->toDateString(),
                PaymentRegister::reference($payment),
                $payment->contact->name ?? '',
                trim(($payment->cashAccount->code ?? '').' '.($payment->cashAccount->name ?? '')),
                PaymentRegister::methodLabel($payment),
                Centavos::decimal($payment->amount_centavos),
                Centavos::decimal($payment->unallocated()->centavos()),
                ucfirst($payment->status),
                $payment->journalEntry->entry_number ?? '',
            ];
        }

        foreach ($this->totals as $total) {
            $rows[] = [
                'Total '.$total['status'].' ('.$total['count'].')', '', '', '', '',
                Centavos::decimal($total['amount_centavos']),
                Centavos::decimal($total['unapplied_centavos']),
                '', '',
            ];
        }

        return $rows;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($cell->getRow() > self::HEADING_ROW && in_array($cell->getColumn(), ['F', 'G'], true) && is_string($value) && preg_match('/^-?\d+\.\d{2}$/D', $value) === 1) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return $this->filters->title();
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return ['A' => 22, 'B' => 24, 'C' => 32, 'D' => 28, 'E' => 16, 'F' => 18, 'G' => 18, 'H' => 12, 'I' => 20];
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
            $firstTotal = self::HEADING_ROW + $this->payments->count() + 1;
            $lastRow = $firstTotal + count($this->totals) - 1;

            $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A'.self::HEADING_ROW.':I'.self::HEADING_ROW)->getFont()->setBold(true);
            $sheet->getStyle('F'.self::HEADING_ROW.':G'.self::HEADING_ROW)->getAlignment()->setHorizontal('right');
            $sheet->freezePane('A'.(self::HEADING_ROW + 1));

            if ($lastRow > self::HEADING_ROW) {
                // A CSV is written from the *displayed* value, so thousands
                // separators would reach the file and stop it reading as numbers.
                $money = 'F'.(self::HEADING_ROW + 1).':G'.$lastRow;
                $this->forCsv
                    ? $sheet->getStyle($money)->getNumberFormat()->setFormatCode('0.00')
                    : SpreadsheetMoneyFormatter::apply($sheet, $money);
                $sheet->getStyle('A'.$firstTotal.':I'.$lastRow)->getFont()->setBold(true);
            }
        }];
    }
}
