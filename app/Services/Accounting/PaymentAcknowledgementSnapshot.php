<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Services\SchoolLogo;
use DomainException;
use Illuminate\Support\Facades\DB;

final class PaymentAcknowledgementSnapshot
{
    public function __construct(private readonly SchoolLogo $logo) {}

    /** @return array<string, mixed> */
    public function capture(Payment $payment, School $school): array
    {
        $tenant = School::current();
        if (DB::transactionLevel() === 0 || ! $tenant instanceof School
            || $tenant->id !== $school->id || $payment->school_id !== $school->id
            || $payment->currency !== $school->base_currency) {
            throw new DomainException('Receipt issuance requires a locked payment in the current organisation and currency.');
        }
        if (! $payment->isReceipt() || ! $payment->isPosted() || $payment->posted_at === null) {
            throw new DomainException('Only posted customer payments can receive a payment receipt.');
        }
        $postedAt = $payment->posted_at;
        if ($payment->amount_centavos <= 0 || $payment->allocated_centavos < 0
            || $payment->allocated_centavos > $payment->amount_centavos) {
            throw new DomainException('The payment amount and allocation totals are inconsistent.');
        }
        $contact = $payment->contact()->where('school_id', $school->id)->lockForUpdate()->first();
        if ($contact === null || ! $contact->is_customer) {
            throw new DomainException('The payment must identify a customer in the same organisation.');
        }
        $entry = $payment->journalEntry()->where('school_id', $school->id)->lockForUpdate()->first();
        if ($entry === null || ! $entry->isPosted() || $entry->hasBeenReversed() || $entry->isReversal()
            || $entry->posted_at === null || $entry->source_type !== Payment::class
            || $entry->source_id !== $payment->id || $entry->currency !== $payment->currency
            || ! $entry->date->isSameDay($payment->payment_date)
            || $entry->reversalEntries()->where('school_id', $school->id)->lockForUpdate()->first() !== null) {
            throw new DomainException('The original payment posting is missing, reversed or inconsistent.');
        }
        $this->assertPostingAmounts($payment, $entry);

        $allocations = [];
        $allocated = 0;
        foreach ($payment->allocations()->orderBy('invoice_id')->orderBy('id')->lockForUpdate()->get() as $allocation) {
            $invoice = $allocation->invoice()->where('school_id', $school->id)->lockForUpdate()->first();
            if ($allocation->school_id !== $school->id || $allocation->currency !== $payment->currency
                || $allocation->amount_centavos <= 0 || $invoice === null || ! $invoice->isSales()
                || ! $invoice->isIssued() || $invoice->contact_id !== $payment->contact_id
                || $invoice->currency !== $payment->currency) {
                throw new DomainException('Payment allocations must reference issued sales invoices for the same customer and currency.');
            }
            $allocated += $allocation->amount_centavos;
            $allocations[] = [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->number,
                'invoice_issue_date' => $invoice->issue_date->toDateString(),
                'student_name' => $invoice->student_name,
                'amount_centavos' => $allocation->amount_centavos,
            ];
        }
        if ($allocated !== $payment->allocated_centavos) {
            throw new DomainException('Payment allocation rows do not reconcile to the posted payment.');
        }

        return [
            'version' => 2,
            'school_name' => $school->registered_name ?: $school->name,
            'school_email' => $school->email,
            'school_address' => $school->business_address,
            'school_tin' => $school->tin,
            'tax_id_label' => $school->tax_id_label,
            'logo_url' => $this->logo->dataUri($school),
            'logo_original_url' => $this->logo->absoluteUrl($school),
            'payer_name' => $contact->name,
            'payer_email' => $contact->email,
            'payer_address' => $contact->address,
            'payer_tin' => $contact->tin,
            'payment_id' => $payment->id,
            'payment_date' => $payment->payment_date->toDateString(),
            'payment_method' => $payment->method,
            'payment_reference' => $payment->reference,
            'gateway_provider' => $payment->gateway_provider,
            'gateway_reference' => $payment->gateway_reference,
            'posted_at' => $postedAt->toIso8601String(),
            'amount_centavos' => $payment->amount_centavos,
            'allocated_centavos' => $allocated,
            'unallocated_centavos' => $payment->amount_centavos - $allocated,
            'currency' => $payment->currency,
            'currency_display' => $school->currency_display,
            'allocations' => $allocations,
            'journal_entry_number' => $entry->entry_number,
            'evidence' => [
                'journal_entry_id' => $entry->id,
                'cash_account_id' => $payment->cash_account_id,
                'fee_centavos' => $payment->fee_centavos ?? 0,
                'fee_account_id' => $payment->fee_account_id,
            ],
        ];
    }

    private function assertPostingAmounts(Payment $payment, JournalEntry $entry): void
    {
        $fee = (int) ($payment->fee_centavos ?? 0);
        if ($fee < 0 || $fee > $payment->amount_centavos || ($fee > 0 && $payment->fee_account_id === null)) {
            throw new DomainException('The original gross payment and fee evidence is inconsistent.');
        }
        $lines = $entry->lines()->orderBy('line_number')->lockForUpdate()->get();
        $cash = $lines->firstWhere('line_number', 1);
        if ($cash === null || $cash->account_id !== $payment->cash_account_id
            || $cash->debit_centavos !== $payment->amount_centavos - $fee || $cash->credit_centavos !== 0) {
            throw new DomainException('The original cash posting does not reconcile to the gross payment.');
        }
        $feeLine = $fee > 0 ? $lines->firstWhere('line_number', 2) : null;
        if ($fee > 0 && ($feeLine === null || $feeLine->account_id !== $payment->fee_account_id
            || $feeLine->debit_centavos !== $fee || $feeLine->credit_centavos !== 0)) {
            throw new DomainException('The original fee posting does not reconcile to the gross payment.');
        }
        foreach ($lines as $line) {
            $account = $line->account()->where('school_id', $payment->school_id)->lockForUpdate()->first();
            if ($line->school_id !== $payment->school_id || $line->currency !== $payment->currency || $account === null
                || $line->debit_centavos < 0 || $line->credit_centavos < 0
                || (($line->debit_centavos > 0) === ($line->credit_centavos > 0))
                || ($line->id !== $cash->id && $line->id !== $feeLine?->id && $line->debit_centavos !== 0)) {
                throw new DomainException('Original payment posting lines or accounts are inconsistent.');
            }
        }
        if ($lines->sum('debit_centavos') !== $payment->amount_centavos
            || $lines->sum('credit_centavos') !== $payment->amount_centavos) {
            throw new DomainException('The original posting does not reconcile to the gross payment.');
        }
    }
}
