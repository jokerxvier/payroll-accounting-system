<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\CreditNoteDelivery;
use App\Models\Pas\CreditNoteLine;
use App\Models\Pas\Invoice;
use DomainException;
use Illuminate\Support\Facades\Gate;

final class CreditNoteView
{
    public function __construct(private readonly CreditNoteCalculator $calculator, private readonly CreditNoteReissueRules $reissueRules) {}

    public function canCreateFor(Invoice $invoice): bool
    {
        if (! Gate::allows('create', CreditNote::class) || ! $invoice->isSales() || ! $invoice->isIssued() || $invoice->is_opening_item || $invoice->journal_entry_id === null) {
            return false;
        }
        try {
            return array_sum(array_column($this->calculator->remainingLines($invoice), 'total_centavos')) > 0;
        } catch (DomainException) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    public function source(Invoice $invoice, ?CreditNote $replacing = null): array
    {
        $lines = $this->calculator->remainingLines($invoice, $replacing?->id);

        return ['id' => $invoice->id, 'number' => $invoice->number, 'contact_name' => $invoice->contact?->name,
            'issue_date' => $invoice->issue_date->toDateString(), 'currency' => $invoice->currency,
            'currency_display' => 'code', 'max_credit_centavos' => array_sum(array_column($lines, 'total_centavos')),
            'lines' => array_map(fn (array $line): array => ['id' => $line['source_invoice_line_id'], 'description' => $line['description'], 'remaining_net_centavos' => $line['net_centavos'], 'remaining_tax_centavos' => $line['tax_centavos']], $lines)];
    }

    /** @return array<string, mixed> */
    public function row(CreditNote $note): array
    {
        $note->loadMissing(['contact', 'sourceInvoice', 'allocations']);
        $allocated = (int) $note->allocations->whereNull('reversal_date')->sum('amount_centavos');
        $available = $note->isApproved() ? $note->total_centavos - $allocated : 0;

        return ['id' => $note->id, 'number' => $note->number, 'status' => $note->status, 'revision' => $note->revision,
            'issue_date' => $note->issue_date->toDateString(), 'reason' => $note->reason, 'contact_name' => $note->contact?->name,
            'currency' => $note->currency, 'currency_display' => $note->currency_display,
            'source_invoice' => ['id' => $note->source_invoice_id, 'number' => $note->sourceInvoice?->number],
            'total_centavos' => $note->total_centavos, 'allocated_centavos' => $allocated, 'available_centavos' => $available,
            'can' => ['update' => $note->isDraft() && Gate::allows('update', $note), 'approve' => $note->isDraft() && Gate::allows('approve', $note),
                'allocate' => $available > 0 && Gate::allows('allocate', $note), 'void' => $note->isApproved() && Gate::allows('void', $note),
                'reverse_allocation' => $note->isApproved() && Gate::allows('reverseAllocation', $note), 'download' => Gate::allows('download', $note), 'send' => $note->isApproved() && Gate::allows('send', $note)]];
    }

    /** @return array<string, mixed> */
    public function detail(CreditNote $note): array
    {
        $note->loadMissing(['lines', 'allocations.invoice', 'replacesCreditNote', 'replacementCreditNote']);
        $delivery = CreditNoteDelivery::query()->where('credit_note_id', $note->id)->where('status', 'sent')->latest('id')->first();
        $latest = CreditNoteDelivery::query()->where('credit_note_id', $note->id)->latest('id')->first();
        $row = $this->row($note);
        $permissions = (array) $row['can'];
        $permissions['reissue'] = $note->isApproved() && Gate::allows('reissue', $note) && Gate::allows('create', CreditNote::class) && Gate::allows('void', $note) && $this->reissueRules->refusal($note) === null;

        return [...$row, 'can' => $permissions, 'net_centavos' => $note->net_centavos, 'tax_centavos' => $note->tax_centavos,
            'source_invoice_line_ids' => $note->lines->pluck('source_invoice_line_id')->all(),
            'approved_at' => $note->approved_at?->toIso8601String(), 'voided_at' => $note->voided_at?->toIso8601String(),
            'void_date' => $note->void_date?->toDateString(), 'void_reason' => $note->void_reason,
            'reissue_reason' => $note->reissue_reason,
            'reissue_source' => $note->replacesCreditNote === null ? null : ['id' => $note->replacesCreditNote->id, 'number' => $note->replacesCreditNote->number],
            'reissue_replacement' => $note->replacementCreditNote === null ? null : ['id' => $note->replacementCreditNote->id, 'number' => $note->replacementCreditNote->number],
            'contact_email' => $note->contact?->email, 'sent_at' => $delivery?->sent_at?->toIso8601String(), 'sent_to' => $delivery?->recipient,
            'latest_delivery' => $latest === null ? null : ['status' => $latest->status, 'recipient' => $latest->recipient, 'queued_at' => $latest->queued_at->toIso8601String(), 'sent_at' => $latest->sent_at?->toIso8601String(), 'failed_at' => $latest->failed_at?->toIso8601String(), 'last_error' => $latest->last_error],
            'lines' => $note->lines->map(fn (CreditNoteLine $line): array => ['id' => $line->id, 'source_invoice_line_id' => $line->source_invoice_line_id, 'description' => $line->description, 'net_centavos' => $line->net_centavos, 'tax_centavos' => $line->tax_centavos, 'total_centavos' => $line->total_centavos])->values(),
            'allocations' => $note->allocations->map(fn (CreditNoteAllocation $allocation): array => ['id' => $allocation->id, 'invoice_id' => $allocation->invoice_id, 'invoice_number' => $allocation->invoice?->number, 'amount_centavos' => $allocation->amount_centavos, 'allocation_date' => $allocation->allocation_date->toDateString(), 'reversal_date' => $allocation->reversal_date?->toDateString()])->values()];
    }
}
