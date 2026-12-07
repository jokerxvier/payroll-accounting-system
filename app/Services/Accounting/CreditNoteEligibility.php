<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CreditNoteEligibility
{
    /** @return array{receivable_account_id: int, tax_account_id: ?int} */
    public function assertSource(Invoice $invoice): array
    {
        $school = School::current();
        if (! $school instanceof School || $invoice->school_id !== $school->id || $invoice->currency !== $school->base_currency) {
            throw new DomainException('The invoice must belong to the current organisation and currency.');
        }
        if (! $invoice->isSales() || ! $invoice->isIssued() || $invoice->is_opening_item || $invoice->total_centavos <= 0) {
            throw new DomainException('Select an issued sales invoice with original posting evidence. Opening items are not supported.');
        }
        $lock = DB::transactionLevel() > 0;
        $contact = $invoice->contact()->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if ($contact === null || $contact->school_id !== $invoice->school_id) {
            throw new DomainException('The original payer must belong to the invoice organisation.');
        }
        $entry = $invoice->journalEntry()->when($lock, fn ($query) => $query->lockForUpdate())->with([
            'lines' => fn ($query) => $query->when($lock, fn ($query) => $query->lockForUpdate()),
            'lines.account' => fn ($query) => $query->when($lock, fn ($query) => $query->lockForUpdate()),
        ])->first();
        if ($entry === null || ! $entry->isPosted() || $entry->hasBeenReversed() || $entry->source_type !== Invoice::class || $entry->source_id !== $invoice->id || $entry->school_id !== $invoice->school_id || $entry->currency !== $invoice->currency) {
            throw new DomainException('The original invoice posting is missing, reversed or inconsistent.');
        }
        $lines = $invoice->lines()->when($lock, fn ($query) => $query->lockForUpdate())->get();
        if ($lines->isEmpty() || $lines->sum(fn ($line): int => $line->line_net_centavos + $line->line_tax_centavos) !== $invoice->total_centavos || $lines->sum('line_tax_centavos') !== $invoice->vat_centavos) {
            throw new DomainException('Original invoice line amounts do not reconcile to the issued total.');
        }
        $control = $entry->lines->firstWhere('line_number', 1);
        if ($control === null || $control->debit_centavos !== $invoice->total_centavos || $control->credit_centavos !== 0) {
            throw new DomainException('The original receivable account cannot be established.');
        }
        $remaining = [];
        foreach ($entry->lines as $postedLine) {
            if ($postedLine->school_id !== $invoice->school_id || $postedLine->currency !== $invoice->currency || $postedLine->account === null || $postedLine->account->school_id !== $invoice->school_id) {
                throw new DomainException('Original posting lines and accounts must belong to the invoice organisation.');
            }
            if ($postedLine->id !== $control->id) {
                $remaining[$postedLine->account_id] = ($remaining[$postedLine->account_id] ?? 0) + $postedLine->credit_centavos - $postedLine->debit_centavos;
            }
        }
        foreach ($lines as $line) {
            if ($line->school_id !== $invoice->school_id || $line->currency !== $invoice->currency) {
                throw new DomainException('Original invoice lines belong to another organisation or currency.');
            }
            $remaining[$line->account_id] = ($remaining[$line->account_id] ?? 0) - $line->line_net_centavos;
        }
        $remaining = array_filter($remaining, fn (int $amount): bool => $amount !== 0);
        if (($invoice->vat_centavos === 0 && $remaining !== []) || ($invoice->vat_centavos !== 0 && (count($remaining) !== 1 || reset($remaining) !== $invoice->vat_centavos))) {
            throw new DomainException('Original income and tax accounts cannot be reconciled to the posted invoice.');
        }

        return ['receivable_account_id' => $control->account_id, 'tax_account_id' => $remaining === [] ? null : (int) array_key_first($remaining)];
    }
}
