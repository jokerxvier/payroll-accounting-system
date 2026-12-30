<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Records when an open document is expected to be paid.
 *
 * The one thing about an issued document that may change after approval,
 * because it is not on the document: nothing here reaches the ledger, the
 * PDF, the due date or the ageing. Only these two columns are written, so
 * this cannot become a way around the rule that issued documents are fixed.
 */
final class SetExpectedPayment
{
    /**
     * @throws DomainException The document is a draft, voided or settled.
     */
    public function execute(Invoice $invoice, ?string $date, ?string $note): Invoice
    {
        return DB::transaction(function () use ($invoice, $date, $note): Invoice {
            if (School::current()?->id !== $invoice->school_id) {
                throw new DomainException('The document does not belong to the selected organisation.');
            }

            // Re-read under the lock: a payment may have settled it since the
            // page was opened.
            OrganisationCurrency::lock($invoice->school_id);
            $invoice = Invoice::query()->where('school_id', $invoice->school_id)->lockForUpdate()->findOrFail($invoice->id);

            if (! $invoice->isAwaitingPayment()) {
                throw new DomainException(sprintf(
                    '%s has nothing left to pay, so it cannot take a payment date.',
                    $invoice->number ?? 'This document',
                ));
            }

            $invoice->update([
                'expected_payment_date' => $date,
                'expected_payment_note' => $note,
            ]);

            return $invoice;
        });
    }
}
