<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Exceptions\ClosedAccountingPeriodException;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\Invoice;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Services\Accounting\CreditNoteHistory;
use App\Services\Accounting\InvoiceBalanceService;
use App\Services\Accounting\PaymentPostingService;
use App\Services\OrganisationCurrency;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * `draft → posted`. The moment a payment becomes real.
 *
 * Two things happen together or not at all: the payment reaches the ledger,
 * and every invoice it was allocated against has its balance recomputed.
 *
 * The order matters. The status flips first, because
 * {@see InvoiceBalanceService} counts allocations only from *posted*
 * payments — recomputing before the flip would find nothing and leave every
 * invoice reading unpaid immediately after the payment that settled them.
 *
 * A ledger failure fails the whole thing, as it does for invoice approval.
 * Payroll deliberately swallows one — staff still have to be paid — but there
 * is no equivalent reason to record money as received while the books reject
 * it.
 */
final class PostPayment
{
    public function __construct(
        private readonly PaymentPostingService $poster,
        private readonly InvoiceBalanceService $balances,
    ) {}

    /**
     * @throws DomainException Illegal status, or a payment of nothing.
     * @throws ClosedAccountingPeriodException The payment date falls in a closed period.
     */
    public function execute(Payment $payment, ?int $actorUserId): Payment
    {
        if (! $payment->isDraft()) {
            throw new DomainException(sprintf(
                'Cannot post payment #%d from status [%s]. Only a draft can be posted.',
                $payment->getKey(),
                $payment->status,
            ));
        }

        if ($payment->amount_centavos <= 0) {
            throw new DomainException(sprintf(
                'Payment #%d moves no money. Enter an amount before posting it.',
                $payment->getKey(),
            ));
        }

        return DB::transaction(function () use ($payment, $actorUserId): Payment {
            if (School::current()?->id !== $payment->school_id) {
                throw new DomainException('The payment does not belong to the selected organisation.');
            }
            OrganisationCurrency::lock($payment->school_id);
            $payment = Payment::query()->where('school_id', $payment->school_id)->lockForUpdate()->findOrFail($payment->id);
            if (! $payment->isDraft()) {
                throw new DomainException('This payment has already changed. Reload before posting.');
            }
            $allocated = 0;
            foreach ($payment->allocations()->orderBy('invoice_id')->lockForUpdate()->get() as $allocation) {
                $invoice = Invoice::query()->where('school_id', $payment->school_id)->lockForUpdate()->findOrFail($allocation->invoice_id);
                if (! $invoice->isIssued() || $invoice->contact_id !== $payment->contact_id
                    || $invoice->currency !== $payment->currency
                    || $invoice->type !== ($payment->isReceipt() ? Invoice::TYPE_SALES : Invoice::TYPE_PURCHASE)
                    || $allocation->amount_centavos <= 0
                    || $allocation->amount_centavos > $this->balances->remainingCentavosFor($invoice)) {
                    throw new DomainException('An allocated invoice changed or no longer has enough outstanding balance. Review this payment before posting.');
                }
                if (CreditNote::query()->where('source_invoice_id', $invoice->id)->whereIn('status', ['approved', 'voided'])->lockForUpdate()->first(['id']) !== null || CreditNoteAllocation::query()->where('invoice_id', $invoice->id)->lockForUpdate()->first(['id']) !== null) {
                    app(CreditNoteHistory::class)->assertDateNotBeforeActivity($invoice, $payment->payment_date);
                }
                $allocated += $allocation->amount_centavos;
            }
            if ($allocated !== $payment->allocated_centavos || $allocated > $payment->amount_centavos) {
                throw new DomainException('The payment allocations no longer match its amount. Review the payment.');
            }
            $payment->forceFill([
                'status' => Payment::STATUS_POSTED,
                'posted_at' => now(),
                'posted_by_user_id' => $actorUserId,
            ])->save();

            $this->poster->post($payment, $actorUserId);

            // After the flip — see the class docblock.
            $this->balances->recomputeFor($payment);

            return $payment->refresh();
        });
    }
}
