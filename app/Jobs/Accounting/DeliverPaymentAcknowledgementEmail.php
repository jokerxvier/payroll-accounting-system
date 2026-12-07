<?php

declare(strict_types=1);

namespace App\Jobs\Accounting;

use App\Mail\PaymentAcknowledgementIssuedMail;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\PaymentAcknowledgementDelivery;
use App\Models\Pas\School;
use App\Services\Documents\DocumentArchiveStore;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Multitenancy\Jobs\TenantAware;
use Spatie\Multitenancy\Models\Tenant;
use Throwable;

final class DeliverPaymentAcknowledgementEmail implements ShouldQueue, TenantAware
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $schoolId,
        public readonly int $paymentId,
        public readonly int $acknowledgementId,
        public readonly int $deliveryId,
    ) {}

    public function handle(DocumentArchiveStore $archives): void
    {
        $claimed = DB::transaction(function (): bool {
            [$payment, $delivery] = $this->lockContext();
            if ($delivery->status !== PaymentAcknowledgementDelivery::STATUS_QUEUED || $delivery->attempted_at !== null) {
                return false;
            }
            if (! $payment->isPosted() || ! $payment->isReceipt()) {
                $this->cancel($delivery);

                return false;
            }
            $delivery->update(['attempted_at' => now()]);

            return true;
        });
        if (! $claimed) {
            return;
        }

        try {
            // Commit the attempt claim first, then hold the payment lock during
            // transport handoff so a void cannot race a still-valid original.
            DB::transaction(function () use ($archives): void {
                [$payment, $delivery] = $this->lockContext();
                if ($delivery->status !== PaymentAcknowledgementDelivery::STATUS_QUEUED) {
                    return;
                }
                if (! $payment->isPosted() || ! $payment->isReceipt()) {
                    $this->cancel($delivery);

                    return;
                }
                $archive = DocumentArchive::query()->where('school_id', $this->schoolId)
                    ->where('document_type', 'payment_ack')->where('document_id', $this->acknowledgementId)
                    ->lockForUpdate()->findOrFail($delivery->document_archive_id);
                Mail::to($delivery->recipient)->sendNow(new PaymentAcknowledgementIssuedMail(
                    $delivery->payload, base64_encode($archives->bytes($archive)),
                ));
                $delivery->update(['status' => PaymentAcknowledgementDelivery::STATUS_SENT, 'sent_at' => now(), 'last_error' => null]);
            });
        } catch (Throwable $exception) {
            $this->failed($exception);
            report($exception);
        }
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function (): void {
            [$payment, $delivery] = $this->lockContext();
            if ($delivery->status !== PaymentAcknowledgementDelivery::STATUS_QUEUED) {
                return;
            }
            if (! $payment->isPosted() || ! $payment->isReceipt()) {
                $this->cancel($delivery);

                return;
            }
            $delivery->update([
                'status' => PaymentAcknowledgementDelivery::STATUS_FAILED, 'failed_at' => now(),
                'last_error' => $delivery->attempted_at === null
                    ? 'The message could not be queued. Please create a new send request.'
                    : 'Delivery could not be confirmed. Check with the recipient before sending again.',
            ]);
        });
    }

    /** @return array{Payment, PaymentAcknowledgementDelivery} */
    private function lockContext(): array
    {
        $school = Tenant::current();
        if (! $school instanceof School || $school->id !== $this->schoolId) {
            throw new DomainException('This delivery does not belong to the current organisation.');
        }
        School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
        $payment = Payment::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($this->paymentId);
        PaymentAcknowledgement::query()->where('school_id', $school->id)->where('payment_id', $payment->id)
            ->lockForUpdate()->findOrFail($this->acknowledgementId);
        $delivery = PaymentAcknowledgementDelivery::query()->where('school_id', $school->id)
            ->where('payment_acknowledgement_id', $this->acknowledgementId)->lockForUpdate()->findOrFail($this->deliveryId);

        return [$payment, $delivery];
    }

    private function cancel(PaymentAcknowledgementDelivery $delivery): void
    {
        $delivery->update([
            'status' => PaymentAcknowledgementDelivery::STATUS_CANCELLED, 'cancelled_at' => now(),
            'last_error' => 'The payment is no longer posted and active. This message was cancelled.',
        ]);
    }
}
