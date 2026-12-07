<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Jobs\Accounting\DeliverPaymentAcknowledgementEmail;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\PaymentAcknowledgementDelivery;
use App\Models\Pas\School;
use App\Services\Documents\DocumentArchiveStore;
use DomainException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class SendPaymentAcknowledgementEmail
{
    public function __construct(private readonly DocumentArchiveStore $archives) {}

    public function execute(PaymentAcknowledgement $acknowledgement, string $recipient, int $actorUserId, string $idempotencyKey): PaymentAcknowledgementDelivery
    {
        $school = $this->archives->assertTenant($acknowledgement);
        $recipient = trim($recipient);
        Validator::make(['recipient' => $recipient, 'idempotency_key' => $idempotencyKey], [
            'recipient' => ['required', 'email:rfc', 'max:254'], 'idempotency_key' => ['required', 'uuid'],
        ])->validate();

        $delivery = DB::transaction(function () use ($school, $acknowledgement, $recipient, $actorUserId, $idempotencyKey): PaymentAcknowledgementDelivery {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($acknowledgement->payment_id);
            $current = PaymentAcknowledgement::query()->where('school_id', $school->id)->where('payment_id', $payment->id)
                ->lockForUpdate()->findOrFail($acknowledgement->id);
            if (! $payment->isReceipt() || ! $payment->isPosted()) {
                throw new DomainException('Only acknowledgements of posted, active customer payments can be emailed.');
            }
            $existing = PaymentAcknowledgementDelivery::query()->where('school_id', $school->id)
                ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->payment_acknowledgement_id !== $current->id || $existing->recipient !== $recipient) {
                    throw new DomainException('This send request was already used for a different document or recipient.');
                }

                return $existing;
            }
            $archive = $this->archives->find($current)
                ?? throw new DomainException('The original acknowledgement archive is unavailable. It cannot be reconstructed.');
            $this->archives->bytes($archive);
            $delivery = PaymentAcknowledgementDelivery::query()->create([
                'school_id' => $school->id, 'payment_acknowledgement_id' => $current->id,
                'document_archive_id' => $archive->id, 'requested_by_user_id' => $actorUserId,
                'idempotency_key' => $idempotencyKey, 'recipient' => $recipient, 'payload' => $archive->metadata,
                'status' => PaymentAcknowledgementDelivery::STATUS_QUEUED, 'queued_at' => now(),
            ]);
            $job = new DeliverPaymentAcknowledgementEmail($school->id, $payment->id, $current->id, $delivery->id);
            $schoolId = $school->id;
            DB::afterCommit(static function () use ($schoolId, $job): void {
                School::query()->findOrFail($schoolId)->execute(static function () use ($job): void {
                    try {
                        Bus::dispatch($job);
                    } catch (Throwable $exception) {
                        $job->failed($exception);
                        report($exception);
                    }
                });
            });

            return $delivery;
        });

        return PaymentAcknowledgementDelivery::query()->where('school_id', $school->id)
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->findOrFail($delivery->id);
    }
}
