<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\PaymentAcknowledgementDelivery;
use Illuminate\Support\Facades\Gate;

final class PaymentAcknowledgementView
{
    public function creationError(Payment $payment): ?string
    {
        if (! $payment->isReceipt() || ! $payment->isPosted()) {
            return null;
        }
        if ($payment->journal_entry_id === null) {
            return 'This payment has no original accounting entry. Review its posting before creating an acknowledgement.';
        }

        return null;
    }

    public function canCreateFor(Payment $payment): bool
    {
        return $payment->isReceipt() && $payment->isPosted()
            && $this->creationError($payment) === null
            && Gate::allows('create', [PaymentAcknowledgement::class, $payment]);
    }

    /** @return array<string, mixed>|null */
    public function forPayment(Payment $payment): ?array
    {
        $acknowledgement = PaymentAcknowledgement::query()->where('school_id', $payment->school_id)
            ->where('payment_id', $payment->id)->first();
        if ($acknowledgement === null) {
            return null;
        }
        $acknowledgement->setRelation('payment', $payment);
        $latest = PaymentAcknowledgementDelivery::query()->where('school_id', $payment->school_id)
            ->where('payment_acknowledgement_id', $acknowledgement->id)->latest('id')->first();

        return [
            'id' => $acknowledgement->id, 'number' => $acknowledgement->number,
            'issue_date' => $acknowledgement->issue_date->toDateString(),
            'issued_at' => $acknowledgement->issued_at->toIso8601String(),
            'payment_date' => $acknowledgement->snapshot['payment_date'],
            'currency' => $acknowledgement->currency, 'currency_display' => $acknowledgement->currency_display,
            'amount_centavos' => $acknowledgement->amount_centavos,
            'allocated_centavos' => $acknowledgement->allocated_centavos,
            'unallocated_centavos' => $acknowledgement->unallocated_centavos,
            'is_voided' => $payment->isVoided(),
            'latest_delivery' => $latest === null ? null : [
                'id' => $latest->id, 'recipient' => $latest->recipient, 'status' => $latest->status,
                'queued_at' => $latest->queued_at->toIso8601String(),
                'sent_at' => $latest->sent_at?->toIso8601String(),
                'failed_at' => $latest->failed_at?->toIso8601String(),
                'cancelled_at' => $latest->cancelled_at?->toIso8601String(),
                'last_error' => $latest->last_error,
            ],
            'can' => [
                'download' => Gate::allows('download', $acknowledgement),
                'send' => $payment->isPosted() && Gate::allows('send', $acknowledgement),
            ],
        ];
    }
}
