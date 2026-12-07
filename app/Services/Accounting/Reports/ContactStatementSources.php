<?php

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\JournalEntryLine;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAllocation;
use App\Models\Pas\School;
use Illuminate\Database\Eloquent\Collection;

final readonly class ContactStatementSources
{
    /**
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, Payment>  $payments
     * @param  Collection<int, CreditNote>  $credits
     * @param  Collection<int, PaymentAllocation>  $paymentAllocations
     * @param  Collection<int, CreditNoteAllocation>  $creditAllocations
     * @param  Collection<int, JournalEntry>  $entries
     * @param  Collection<int, JournalEntryLine>  $lines
     * @param  Collection<int, Invoice>  $openingInvoices
     * @param  Collection<int, InvoiceLine>  $openingLines
     * @param  Collection<int, ChartOfAccount>  $accounts
     */
    public function __construct(
        public School $school,
        public Contact $contact,
        public Collection $invoices,
        public Collection $payments,
        public Collection $credits,
        public Collection $paymentAllocations,
        public Collection $creditAllocations,
        public Collection $entries,
        public Collection $lines,
        public Collection $openingInvoices,
        public Collection $openingLines,
        public Collection $accounts,
    ) {}
}
