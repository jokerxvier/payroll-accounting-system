<?php

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Repositories\Contracts\AccountingTaxReportRepositoryInterface;
use Carbon\CarbonImmutable;
use LogicException;
use stdClass;

/**
 * @phpstan-type TaxRow array{id:int,date:string,journal_entry_id:int,entry_number:string,reference:?string,description:?string,source_type:string,is_reversal:bool,account_code:string,account_name:string,tax_type:string,debit_centavos:int,credit_centavos:int,tax_centavos:int}
 * @phpstan-type TaxTotals array{output_tax_centavos:int,input_tax_centavos:int,net_tax_centavos:int,entry_count:int}
 */
final class AccountingTaxReportService
{
    public const NOTES = [
        'Posted input and output tax-account movements, by journal date. Credit notes and reversals appear on their own posting dates; later reversals do not remove earlier activity.',
        'Includes manual tax-account adjustments. Opening balances and their reversals, unposted entries, and documents with no tax-account movement are excluded.',
        'Net tax movement is output tax less input tax recorded in this period. This is an internal report, not a tax return or an amount payable to a tax authority.',
    ];

    public function __construct(private readonly AccountingTaxReportRepositoryInterface $repository) {}

    /** @return array<string, mixed> */
    public function report(CarbonImmutable $from, CarbonImmutable $to, ?int $perPage = 25): array
    {
        $school = School::current();
        if (! $school instanceof School) {
            throw new LogicException('A current school is required to read a tax report.');
        }

        $totals = $this->repository->totals($school->id, $school->base_currency, $from, $to);
        $ytdFrom = $to->startOfYear();
        $ytdTotals = $from->isSameDay($ytdFrom)
            ? $totals
            : $this->repository->totals($school->id, $school->base_currency, $ytdFrom, $to);
        $rows = $perPage === null
            ? $this->repository->all($school->id, $school->base_currency, $from, $to)->map($this->row(...))->values()->all()
            : $this->repository->paginate($school->id, $school->base_currency, $from, $to, $perPage)
                ->through($this->row(...))->appends(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'per_page' => $perPage]);

        return [
            'currency' => $school->base_currency,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => $this->totals($totals),
            'ytd_from' => $ytdFrom->toDateString(),
            'ytd_to' => $to->toDateString(),
            'ytd_totals' => $this->totals($ytdTotals),
            'rows' => $rows,
            'notes' => self::NOTES,
        ];
    }

    /** @return TaxTotals */
    private function totals(stdClass $totals): array
    {
        return [
            'output_tax_centavos' => (int) $totals->output_tax_centavos,
            'input_tax_centavos' => (int) $totals->input_tax_centavos,
            'net_tax_centavos' => (int) $totals->output_tax_centavos - (int) $totals->input_tax_centavos,
            'entry_count' => (int) $totals->entry_count,
        ];
    }

    /** @return TaxRow */
    private function row(stdClass $line): array
    {
        $output = $line->system_code === ChartOfAccount::SYSTEM_VAT_OUTPUT;
        $debit = (int) $line->debit_centavos;
        $credit = (int) $line->credit_centavos;

        return [
            'id' => (int) $line->id,
            'date' => substr($line->date, 0, 10),
            'journal_entry_id' => (int) $line->journal_entry_id,
            'entry_number' => $line->entry_number,
            'reference' => $line->reference,
            'description' => $line->description,
            'source_type' => match ($line->source_type) {
                Invoice::class => $output ? 'sales_invoice' : 'purchase_bill',
                CreditNote::class => 'credit_note',
                default => 'adjustment',
            },
            'is_reversal' => $line->reversal_of_entry_id !== null,
            'account_code' => $line->account_code,
            'account_name' => $line->account_name,
            'tax_type' => $output ? 'output' : 'input',
            'debit_centavos' => $debit,
            'credit_centavos' => $credit,
            'tax_centavos' => $output ? $credit - $debit : $debit - $credit,
        ];
    }
}
