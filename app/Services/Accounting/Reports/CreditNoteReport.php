<?php

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Support\DayBoundary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The credit note report: one query behind the page, its totals, and every
 * export.
 *
 * The period selects credit notes by issue date. Applied and unapplied are
 * what is true today, not at the end of the period: a credit issued in
 * October and used in December reads as applied in October's report.
 *
 * Totals are kept per status and never added together. A draft has credited
 * nobody and a voided one has been reversed, so a sum of all three would
 * describe nothing that happened.
 *
 * @phpstan-type CreditNoteReportRow array{id: int, number: string, issue_date: string, customer: string, invoice_id: int, invoice_number: ?string, reason: string, status: string, net_centavos: int, tax_centavos: int, total_centavos: int, applied_centavos: int, unapplied_centavos: int}
 * @phpstan-type CreditNoteReportTotal array{status: string, count: int, net_centavos: int, tax_centavos: int, total_centavos: int, applied_centavos: int, unapplied_centavos: int}
 */
final class CreditNoteReport
{
    /** @return Builder<CreditNote> */
    public function query(CreditNoteReportFilters $filters): Builder
    {
        $after = $filters->from !== null ? DayBoundary::start($filters->from) : null;
        $before = $filters->to !== null ? DayBoundary::end($filters->to) : null;

        return CreditNote::query()
            ->when($after !== null, fn (Builder $query) => $query->where('issue_date', '>=', $after))
            ->when($before !== null, fn (Builder $query) => $query->where('issue_date', '<=', $before))
            ->when($filters->customer !== null, fn (Builder $query) => $query->where('contact_id', $filters->customer?->id))
            ->when($filters->status !== null, fn (Builder $query) => $query->where('status', $filters->status));
    }

    /** @return Builder<CreditNote> */
    public function rows(CreditNoteReportFilters $filters): Builder
    {
        return $this->query($filters)
            ->with([
                'contact:id,name',
                'sourceInvoice:id,number',
                'allocations' => fn ($query) => $query->whereNull('reversal_date'),
            ])
            ->orderByDesc('issue_date')
            ->orderByDesc('id');
    }

    /** @return CreditNoteReportRow */
    public function row(CreditNote $note): array
    {
        $applied = (int) $note->allocations->whereNull('reversal_date')->sum('amount_centavos');

        return [
            'id' => $note->id,
            'number' => $note->number,
            'issue_date' => $note->issue_date->toDateString(),
            'customer' => $note->contact->name ?? '',
            'invoice_id' => $note->source_invoice_id,
            'invoice_number' => $note->sourceInvoice?->number,
            'reason' => $note->reason,
            'status' => $note->status,
            'net_centavos' => $note->net_centavos,
            'tax_centavos' => $note->tax_centavos,
            'total_centavos' => $note->total_centavos,
            'applied_centavos' => $applied,
            'unapplied_centavos' => $this->unapplied($note->status, $note->total_centavos, $applied),
        ];
    }

    /**
     * Totals for the whole filtered set, one entry per status that has any.
     *
     * @return list<CreditNoteReportTotal>
     */
    public function totals(CreditNoteReportFilters $filters): array
    {
        $rows = $this->query($filters)
            ->toBase()
            ->select('status')
            ->selectRaw('COUNT(*) as note_count')
            ->selectRaw('SUM(net_centavos) as net_total')
            ->selectRaw('SUM(tax_centavos) as tax_total')
            ->selectRaw('SUM(total_centavos) as grand_total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $totals = [];

        foreach (array_keys(CreditNoteReportFilters::STATUS_LABELS) as $status) {
            $row = $rows->get($status);

            if ($row === null) {
                continue;
            }

            $applied = (int) CreditNoteAllocation::query()
                ->whereNull('reversal_date')
                ->whereIn('credit_note_id', $this->query($filters)->where('status', $status)->select('id'))
                ->sum('amount_centavos');
            $total = (int) $row->grand_total;

            $totals[] = [
                'status' => $status,
                'count' => (int) $row->note_count,
                'net_centavos' => (int) $row->net_total,
                'tax_centavos' => (int) $row->tax_total,
                'total_centavos' => $total,
                'applied_centavos' => $applied,
                'unapplied_centavos' => $this->unapplied($status, $total, $applied),
            ];
        }

        return $totals;
    }

    /**
     * Everything an export prints.
     *
     * Read in one transaction so a credit applied midway cannot leave a file
     * whose rows do not add up to its own totals.
     *
     * @return array{rows: list<CreditNoteReportRow>, totals: list<CreditNoteReportTotal>}
     */
    public function export(CreditNoteReportFilters $filters): array
    {
        return DB::transaction(fn (): array => [
            'rows' => array_values($this->rows($filters)->get()->map(fn (CreditNote $note): array => $this->row($note))->all()),
            'totals' => $this->totals($filters),
        ]);
    }

    /** Only an issued credit note has credit left to use. */
    private function unapplied(string $status, int $total, int $applied): int
    {
        return $status === CreditNote::STATUS_APPROVED ? $total - $applied : 0;
    }
}
