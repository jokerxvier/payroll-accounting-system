<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;

final class InvoiceReissueRules
{
    public function __construct(private readonly InvoiceBalanceService $balances) {}

    public function refusal(Invoice $invoice): ?string
    {
        if ($invoice->school_id !== School::current()?->id) {
            return 'The invoice does not belong to the selected organisation.';
        }

        if (! $invoice->isSales() || ! $invoice->isIssued() || $invoice->is_opening_item || $invoice->journal_entry_id === null) {
            return 'Only an issued customer invoice posted in this system can be voided and reissued.';
        }

        if ($invoice->replacementInvoice()->exists()) {
            return 'This invoice already has a replacement. Open the existing replacement instead.';
        }

        if ($this->balances->allocatedCentavosFor($invoice) !== 0
            || $this->balances->creditedCentavosFor($invoice) !== 0
            || CreditNote::query()->where('source_invoice_id', $invoice->id)->where('status', CreditNote::STATUS_APPROVED)->exists()) {
            return 'Reverse active payments and credit notes before voiding and reissuing this invoice.';
        }

        return null;
    }
}
