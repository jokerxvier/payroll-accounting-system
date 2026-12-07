<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Actions\Accounting\PostJournalEntry;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\JournalEntryLine;
use App\Models\Pas\Payment;
use DomainException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Posts a payment to the general ledger.
 *
 * A receipt:
 *
 *   DR  cash / bank account              amount
 *     CR  AR control (contact override)    allocated
 *     CR  Advances from Customers          amount − allocated   (omitted at 0)
 *
 * A disbursement is the mirror image: the allocated part debits the payable,
 * any excess debits Advances to Suppliers, and the whole amount credits cash.
 *
 * The advances line is what makes an overpayment honest. Crediting the full
 * amount to the receivable would drive a customer's balance negative and call
 * a liability an asset owed backwards; money received against no invoice is
 * something the school still owes in goods, and it belongs on its own line
 * where a balance sheet can show it.
 *
 * Idempotent on `journal_entry_id`, as invoice and payroll posting are. A
 * retried job or a double-clicked button would otherwise double both the cash
 * and the receivable.
 */
final class PaymentPostingService
{
    public function __construct(
        private readonly PostJournalEntry $poster,
        private readonly ControlAccountResolver $controlAccounts,
    ) {}

    /**
     * @throws DomainException Nothing to post, or the figures disagree.
     * @throws RuntimeException A required system account is missing.
     */
    public function post(Payment $payment, ?int $actorUserId): JournalEntry
    {
        if ($payment->journal_entry_id !== null) {
            $existing = JournalEntry::query()->where('school_id', $payment->school_id)
                ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())
                ->find($payment->journal_entry_id);

            if ($existing !== null) {
                return $existing;
            }
        }

        if ($payment->amount_centavos <= 0) {
            throw new DomainException(sprintf(
                'Payment #%d moves no money, so there is nothing to post.',
                $payment->getKey(),
            ));
        }

        if ($payment->allocated_centavos > $payment->amount_centavos) {
            // Belt and braces: ApplyPaymentAllocations refuses this already.
            // Reaching it here would mean the two disagree, which is worth
            // failing loudly over rather than posting a lopsided entry.
            throw new DomainException(sprintf(
                'Payment #%d has %s allocated against an amount of %s.',
                $payment->getKey(),
                $payment->allocated()->toDecimalString(),
                $payment->amount()->toDecimalString(),
            ));
        }

        $isReceipt = $payment->isReceipt();
        $allocated = $payment->allocated_centavos;
        $advance = $payment->amount_centavos - $allocated;
        $fee = $payment->fee_centavos ?? 0;

        if ($fee > 0 && $payment->fee_account_id === null) {
            throw new DomainException(
                'This payment carries a gateway fee but no account to expense it to.'
            );
        }

        return DB::transaction(function () use (
            $payment,
            $actorUserId,
            $isReceipt,
            $allocated,
            $advance,
            $fee,
        ): JournalEntry {
            $entry = JournalEntry::create([
                'date' => $payment->payment_date,
                'reference' => $payment->reference ?? sprintf('PAY-%d', $payment->getKey()),
                'narration' => $this->narration($payment),
                'status' => JournalEntry::STATUS_DRAFT,
                // The forward trace: a posted figure walks back to the
                // payment that caused it.
                'source_type' => Payment::class,
                'source_id' => $payment->getKey(),
            ]);

            $lineNumber = 1;
            $description = $this->narration($payment);

            // Cash moves by what actually reached (or left) the bank.
            //
            // A gateway settles net: a customer pays ₱1,000 and ₱975 arrives,
            // the gateway keeping ₱25. `amount_centavos` stays the GROSS —
            // that is what the customer paid and what settles the receivable
            // — so the fee is split out as its own expense rather than
            // quietly shrinking the receipt. Recording the net instead would
            // leave the invoice `partially_paid` forever, ₱25 short, and fill
            // Aged Receivables with residue nobody can collect.
            //
            // A disbursement works the other way: the fee is money leaving on
            // top of what the supplier received, so cash moves by amount+fee.
            $cashCentavos = $isReceipt
                ? $payment->amount_centavos - $fee
                : $payment->amount_centavos + $fee;

            JournalEntryLine::create([
                'journal_entry_id' => $entry->getKey(),
                'line_number' => $lineNumber++,
                'account_id' => $payment->cash_account_id,
                'debit_centavos' => $isReceipt ? $cashCentavos : 0,
                'credit_centavos' => $isReceipt ? 0 : $cashCentavos,
                'description' => $description,
            ]);

            // The fee is an expense either way — a cost of collecting, not a
            // reduction of what the customer owed.
            if ($fee > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->getKey(),
                    'line_number' => $lineNumber++,
                    'account_id' => $payment->fee_account_id,
                    'debit_centavos' => $fee,
                    'credit_centavos' => 0,
                    'description' => sprintf('%s — gateway fee', $description),
                ]);
            }

            if ($allocated > 0) {
                $controls = [];
                // Every evidence read must be a current read. A caller may have
                // established a MySQL repeatable-read snapshot before obtaining
                // the school lock; ordinary eager loads could miss a new posting.
                $allocations = $payment->allocations()->where('school_id', $payment->school_id)
                    ->orderBy('invoice_id')->lockForUpdate()->get();
                foreach ($allocations as $allocation) {
                    $invoice = $allocation->invoice()->where('school_id', $payment->school_id)
                        ->lockForUpdate()->first() ?? throw new DomainException('An allocated invoice is missing.');
                    $original = $invoice->journalEntry()->where('school_id', $payment->school_id)->lockForUpdate()->first();
                    if ($invoice->journal_entry_id !== null && $original === null) {
                        throw new DomainException('An allocated invoice posting is missing.');
                    }
                    if ($original !== null && (! $original->isPosted() || $original->hasBeenReversed())) {
                        throw new DomainException('An allocated invoice posting has been reversed or is not posted.');
                    }
                    if ($original !== null) {
                        $controlLine = $original->lines()->where('school_id', $payment->school_id)
                            ->where('line_number', 1)->lockForUpdate()->first()
                            ?? throw new DomainException('The original invoice control account evidence is missing.');
                        $controlId = $controlLine->account_id;
                    } else {
                        // Imported legacy documents without an original posting
                        // retain the existing contact-control mapping behavior.
                        $contact = $payment->contact()->where('school_id', $payment->school_id)->lockForUpdate()->first();
                        $controlId = $this->controlAccounts->resolve($contact, $isReceipt)->id;
                    }
                    $controls[$controlId] = ($controls[$controlId] ?? 0) + $allocation->amount_centavos;
                }
                if (array_sum($controls) !== $allocated) {
                    throw new DomainException('Payment allocations do not match the amount being posted.');
                }
                foreach ($controls as $controlId => $amount) {
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->getKey(),
                        'line_number' => $lineNumber++,
                        'account_id' => $controlId,
                        'debit_centavos' => $isReceipt ? 0 : $amount,
                        'credit_centavos' => $isReceipt ? $amount : 0,
                        'description' => $description,
                    ]);
                }
            }

            if ($advance > 0) {
                $advanceAccount = $this->controlAccounts->systemAccount(
                    $isReceipt
                        ? ChartOfAccount::SYSTEM_CUSTOMER_ADVANCES
                        : ChartOfAccount::SYSTEM_SUPPLIER_ADVANCES,
                );

                JournalEntryLine::create([
                    'journal_entry_id' => $entry->getKey(),
                    'line_number' => $lineNumber++,
                    'account_id' => $advanceAccount->getKey(),
                    'debit_centavos' => $isReceipt ? 0 : $advance,
                    'credit_centavos' => $isReceipt ? $advance : 0,
                    'description' => $description,
                ]);
            }

            $posted = $this->poster->execute($entry->fresh(), $actorUserId);

            $payment->forceFill(['journal_entry_id' => $posted->getKey()])->save();

            return $posted;
        });
    }

    public function hasPosted(Payment $payment): bool
    {
        return $payment->journal_entry_id !== null;
    }

    private function narration(Payment $payment): string
    {
        return sprintf(
            '%s #%d — %s',
            $payment->isReceipt() ? 'Receipt' : 'Disbursement',
            $payment->getKey(),
            $payment->contact?->name ?? 'Unknown contact',
        );
    }
}
