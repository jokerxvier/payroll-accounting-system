<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Jobs\Accounting\DeliverCreditNoteEmail;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteDelivery;
use App\Models\Pas\School;
use App\Services\Accounting\CreditNotePdf;
use App\Services\Documents\DocumentArchiveStore;
use DomainException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class SendCreditNoteEmail
{
    public function __construct(private readonly CreditNotePdf $pdf, private readonly DocumentArchiveStore $archives) {}

    public function execute(CreditNote $note, string $recipient, int $actorUserId, string $idempotencyKey): CreditNoteDelivery
    {
        $school = $this->archives->assertTenant($note);
        $recipient = trim($recipient);
        Validator::make(['recipient' => $recipient, 'idempotency_key' => $idempotencyKey], [
            'recipient' => ['required', 'email:rfc', 'max:254'],
            'idempotency_key' => ['required', 'uuid'],
        ])->validate();

        $delivery = DB::transaction(function () use ($school, $note, $recipient, $actorUserId, $idempotencyKey): CreditNoteDelivery {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $current = CreditNote::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($note->id);
            if (! $current->isApproved()) {
                throw new DomainException('Only approved, active credit notes can be emailed.');
            }
            $existing = CreditNoteDelivery::query()->where('school_id', $school->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                if ($existing->credit_note_id !== $current->id || $existing->recipient !== $recipient) {
                    throw new DomainException('This send request was already used for a different document or recipient.');
                }

                return $existing;
            }

            // Legacy documents are explicitly reconstructed once before any delivery.
            $this->pdf->bytes($current);
            $archive = $this->archives->find($current) ?? throw new DomainException('The issued credit note has no archive.');
            $delivery = CreditNoteDelivery::query()->create([
                'school_id' => $school->id,
                'credit_note_id' => $current->id,
                'document_archive_id' => $archive->id,
                'requested_by_user_id' => $actorUserId,
                'idempotency_key' => $idempotencyKey,
                'recipient' => $recipient,
                'payload' => $archive->metadata,
                'status' => CreditNoteDelivery::STATUS_QUEUED,
                'queued_at' => now(),
            ]);
            $deliveryId = $delivery->id;
            $schoolId = $school->id;

            // Even the sync queue must run after the outermost transaction commits.
            DB::afterCommit(static function () use ($schoolId, $deliveryId): void {
                School::query()->findOrFail($schoolId)->execute(static function () use ($schoolId, $deliveryId): void {
                    try {
                        Bus::dispatch(new DeliverCreditNoteEmail($schoolId, $deliveryId));
                    } catch (Throwable $exception) {
                        CreditNoteDelivery::query()->where('school_id', $schoolId)->whereKey($deliveryId)
                            ->where('status', CreditNoteDelivery::STATUS_QUEUED)->get()->each(
                                fn (CreditNoteDelivery $request) => $request->update([
                                    'status' => CreditNoteDelivery::STATUS_FAILED,
                                    'failed_at' => now(),
                                    'last_error' => 'The message could not be queued. Please create a new send request.',
                                ]),
                            );
                        report($exception);
                    }
                });
            });

            return $delivery;
        });

        return $delivery->fresh() ?? $delivery;
    }
}
