<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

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
use App\Repositories\Contracts\ContactStatementRepositoryInterface;
use App\Services\Accounting\Reports\ContactStatementSources;
use App\Services\OrganisationCurrency;
use Illuminate\Database\Eloquent\Collection;

final class EloquentContactStatementRepository implements ContactStatementRepositoryInterface
{
    public function lockedSources(Contact $contact, string $type): ContactStatementSources
    {
        $school = OrganisationCurrency::lock($contact->school_id);
        $contact = Contact::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($contact->id);
        $invoices = Invoice::query()->where('school_id', $school->id)->where('contact_id', $contact->id)
            ->where('type', $type === 'customer' ? Invoice::TYPE_SALES : Invoice::TYPE_PURCHASE)->orderBy('id')->lockForUpdate()->get();
        $payments = Payment::query()->where('school_id', $school->id)->where('contact_id', $contact->id)
            ->where('type', $type === 'customer' ? Payment::TYPE_RECEIPT : Payment::TYPE_DISBURSEMENT)->orderBy('id')->lockForUpdate()->get();
        $credits = $type === 'customer'
            ? CreditNote::query()->where('school_id', $school->id)->where('contact_id', $contact->id)->orderBy('id')->lockForUpdate()->get()
            : new Collection;
        $paymentAllocations = PaymentAllocation::query()->where('school_id', $school->id)
            ->where(fn ($q) => $q->whereIn('payment_id', $payments->modelKeys())->orWhereIn('invoice_id', $invoices->modelKeys()))
            ->orderBy('id')->lockForUpdate()->get();
        $creditAllocations = CreditNoteAllocation::query()->where('school_id', $school->id)
            ->where(fn ($q) => $q->whereIn('credit_note_id', $credits->modelKeys())->orWhereIn('invoice_id', $invoices->modelKeys()))
            ->orderBy('id')->lockForUpdate()->get();
        $openingInvoices = Invoice::query()->where('school_id', $school->id)->where('is_opening_item', true)
            ->where('type', $type === 'customer' ? Invoice::TYPE_SALES : Invoice::TYPE_PURCHASE)->orderBy('id')->lockForUpdate()->get();
        $openingLines = InvoiceLine::query()->where('school_id', $school->id)->whereIn('invoice_id', $openingInvoices->modelKeys())->orderBy('id')->lockForUpdate()->get();
        $ids = $invoices->pluck('journal_entry_id')->merge($payments->pluck('journal_entry_id'))->merge($credits->pluck('journal_entry_id'))->filter()->values()->all();
        $entries = JournalEntry::query()->where('school_id', $school->id)
            ->where(fn ($q) => $q->whereIn('id', $ids)->orWhereIn('reversal_of_entry_id', $ids)
                ->orWhere(fn ($source) => $source->where('source_type', Invoice::class)->whereIn('source_id', $invoices->modelKeys()))
                ->orWhere(fn ($source) => $source->where('source_type', Payment::class)->whereIn('source_id', $payments->modelKeys()))
                ->orWhere(fn ($source) => $source->where('source_type', CreditNote::class)->whereIn('source_id', $credits->modelKeys()))
                ->orWhere('source_type', JournalEntry::SOURCE_OPENING_BALANCE)->orWhereNull('source_type'))
            ->orderBy('id')->lockForUpdate()->get();
        $lines = JournalEntryLine::query()->where('school_id', $school->id)->whereIn('journal_entry_id', $entries->modelKeys())->orderBy('id')->lockForUpdate()->get();
        $accounts = ChartOfAccount::query()->where('school_id', $school->id)->orderBy('id')->lockForUpdate()->get();

        return new ContactStatementSources($school, $contact, $invoices, $payments, $credits, $paymentAllocations, $creditAllocations, $entries, $lines, $openingInvoices, $openingLines, $accounts);
    }
}
