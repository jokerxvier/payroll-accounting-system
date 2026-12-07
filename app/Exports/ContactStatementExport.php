<?php

declare(strict_types=1);

namespace App\Exports;

use App\Support\Centavos;
use Carbon\CarbonImmutable;
use DomainException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class ContactStatementExport extends StringValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithDrawings, WithProperties, WithStrictNullComparison, WithStyles, WithTitle
{
    /** @var list<list<string>> */
    private array $rows = [];

    /** @var list<int> */
    private array $headings = [];

    /** @var list<int> */
    private array $sections = [];

    /** @param array<string, mixed> $document */
    public function __construct(private readonly array $document)
    {
        $this->buildRows();
    }

    /** @return list<list<string>> */
    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return $this->document['title'];
    }

    /** @return array<string, string|int> */
    public function properties(): array
    {
        return [
            'title' => $this->document['title'].' '.$this->document['number'],
            'creator' => $this->document['organisation']['name'],
            'description' => 'Currency: '.$this->document['currency'].'. Amounts are exact decimal text in major currency units. Saved at '.$this->document['issued_at'].'.',
            'created' => CarbonImmutable::parse($this->document['issued_at'])->getTimestamp(),
        ];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return ['A' => 16, 'B' => 25, 'C' => 25, 'D' => 42, 'E' => 22, 'F' => 22, 'G' => 24];
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:G'.count($this->rows))->getFont()->setName('Calibri')->setSize(11);
        $sheet->getStyle('A1:G'.count($this->rows))->getAlignment()->setWrapText(true)->setVertical('top');
        $sheet->getStyle('E1:G'.count($this->rows))->getAlignment()->setHorizontal('right');
        foreach ([1, 2, 3, 4, 5] as $row) {
            $sheet->mergeCells('A'.$row.':F'.$row);
        }
        foreach ([7, 8, 9, 11, 12, 13, 14, 15] as $row) {
            $sheet->mergeCells('B'.$row.':G'.$row);
        }
        foreach ([16, 17] as $row) {
            $sheet->mergeCells('A'.$row.':G'.$row);
        }
        foreach ($this->sections as $row) {
            $sheet->mergeCells('A'.$row.':G'.$row);
        }
        $sheet->freezePane('A7');
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea('A1:G'.count($this->rows));
        $sheet->getHeaderFooter()->setOddFooter('&L'.$this->document['number'].'&RPage &P of &N');
        $styles = [1 => ['font' => ['bold' => true, 'size' => 16]], 2 => ['font' => ['bold' => true, 'size' => 14]]];
        foreach ([...$this->sections, ...$this->headings] as $row) {
            $styles[$row] = ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E9EDF2']]];
        }

        return $styles;
    }

    /** @return list<MemoryDrawing> */
    public function drawings(): array
    {
        $logo = $this->document['organisation']['logo_data_uri'] ?? null;
        if (! is_string($logo) || $logo === '') {
            return [];
        }
        if (preg_match('#^data:image/(?:png|jpe?g|gif|webp);base64,(.+)$#s', $logo, $matches) !== 1) {
            throw new DomainException('The statement logo could not be embedded.');
        }
        $bytes = base64_decode($matches[1], true);
        if ($bytes === false || ! str_starts_with($logo, 'data:image/')) {
            throw new DomainException('The statement logo could not be embedded.');
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new DomainException('The statement logo could not be embedded.');
        }
        $drawing = new MemoryDrawing;
        $drawing->setName('Organisation logo')->setDescription('Organisation logo');
        $drawing->setImageResource($image)->setRenderingFunction(MemoryDrawing::RENDERING_PNG)->setMimeType(MemoryDrawing::MIMETYPE_PNG);
        $drawing->setHeight(65)->setCoordinates('G1');

        return [$drawing];
    }

    private function buildRows(): void
    {
        $document = $this->document;
        $organisation = $document['organisation'];
        $contact = $document['contact'];
        $this->rows = [
            [$organisation['name']], [$document['title']], ['Statement: '.$document['number']],
            ['Period: '.$document['from_date'].' to '.$document['to_date']], ['Issued: '.$document['issued_at']],
            ['Currency: '.$document['currency']],
            ['Organisation address', $organisation['address'] ?? ''],
            ['Organisation email', $organisation['email'] ?? ''],
            ['Organisation tax ID', $organisation['tin'] ?? ''], [''],
            [$document['type'] === 'customer' ? 'Customer' : 'Supplier', $contact['name']],
            ['Contact code', $contact['code'] ?? ''], ['Contact address', $contact['address'] ?? ''],
            ['Contact email', $contact['email'] ?? ''], ['Contact tax ID', $contact['tin'] ?? ''],
            [$document['type'] === 'customer' ? 'Positive net balance: customer owes the organisation.' : 'Positive net balance: organisation owes the supplier.'],
            ['Negative net balance: available credit or advance. Amounts below are exact decimal text.'], [''],
        ];
        $this->section('Balance summary');
        $this->heading(['Balance', 'Unpaid items', 'Unapplied credits', 'Advances', 'Net balance']);
        foreach (['opening' => 'Opening', 'closing' => 'Closing'] as $key => $label) {
            $balance = $document[$key];
            $this->rows[] = [$label, Centavos::decimal($balance['unpaid_centavos']), Centavos::decimal($balance['unapplied_credit_centavos']), Centavos::decimal($balance['advance_centavos']), Centavos::decimal($balance['net_centavos'])];
        }
        $this->section('Dated activity');
        $this->heading(['Date', 'Reference', 'Activity', 'Description', 'Increase', 'Decrease', 'Running balance']);
        foreach ($document['activity'] as $row) {
            $this->rows[] = [$row['date'], $row['reference'] ?? '', $this->activityLabel($row['type']), $row['description'], Centavos::decimal($row['increase_centavos']), Centavos::decimal($row['decrease_centavos']), Centavos::decimal($row['running_balance_centavos'])];
        }
        if ($document['activity'] === []) {
            $this->rows[] = ['No activity in this period.'];
        }
        $this->rows[] = ['', '', '', 'Closing balance', '', '', Centavos::decimal($document['closing']['net_centavos'])];
        $this->section($document['type'] === 'customer' ? 'Unpaid invoices at the closing date' : 'Unpaid bills at the closing date');
        $this->heading(['Reference', 'Issue date', 'Due date', 'Original / brought forward', 'Paid', 'Credited', 'Unpaid']);
        foreach ($document['invoices'] as $row) {
            $this->rows[] = [$row['number'] ?? '', $row['issue_date'], $row['due_date'] ?? '', Centavos::decimal($row['original_centavos']), Centavos::decimal($row['paid_centavos']), Centavos::decimal($row['credited_centavos']), Centavos::decimal($row['due_centavos'])];
        }
        if ($document['invoices'] === []) {
            $this->rows[] = ['No unpaid items.'];
        }
        $this->section('Unapplied credits at the closing date');
        $this->heading(['Reference', 'Issue date', 'Credit total', 'Applied', 'Available']);
        foreach ($document['credits'] as $row) {
            $this->rows[] = [$row['number'] ?? '', $row['issue_date'], Centavos::decimal($row['total_centavos']), Centavos::decimal($row['applied_centavos']), Centavos::decimal($row['available_centavos'])];
        }
        if ($document['credits'] === []) {
            $this->rows[] = ['No unapplied credits.'];
        }
        $this->section('Advances at the closing date');
        $this->heading(['Reference', 'Payment date', 'Available advance']);
        foreach ($document['advances'] as $row) {
            $this->rows[] = [$row['reference'] ?? '', $row['payment_date'], Centavos::decimal($row['amount_centavos'])];
        }
        if ($document['advances'] === []) {
            $this->rows[] = ['No advances.'];
        }
        $this->section('This saved statement reflects business-dated activity available when issued. A later statement may include later-entered adjustments.');
    }

    /** @param list<string> $row */
    private function heading(array $row): void
    {
        $this->rows[] = $row;
        $this->headings[] = count($this->rows);
    }

    private function section(string $title): void
    {
        $this->rows[] = [''];
        $this->rows[] = [$title];
        $this->sections[] = count($this->rows);
    }

    private function activityLabel(string $type): string
    {
        return ucfirst(str_replace('_', ' ', $type));
    }
}
