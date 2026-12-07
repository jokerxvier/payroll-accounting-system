<?php

declare(strict_types=1);

namespace App\Jobs\Accounting;

use App\Mail\CreditNoteIssuedMail;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteDelivery;
use App\Models\Pas\DocumentArchive;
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

final class DeliverCreditNoteEmail implements ShouldQueue, TenantAware
{
    use Queueable;

    // An ambiguous SMTP handoff must not trigger an automatic duplicate email.
    public int $tries = 1;

    public int $timeout = 30;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $schoolId, public readonly int $deliveryId) {}

    public function handle(DocumentArchiveStore $archives): void
    {
        $this->assertTenant();
        $request = CreditNoteDelivery::query()->where('school_id', $this->schoolId)->findOrFail($this->deliveryId);
        $claimed = DB::transaction(function () use ($request): bool {
            $note = $this->lockNote($request->credit_note_id);
            $delivery = $this->lockDelivery();
            if ($delivery->status !== CreditNoteDelivery::STATUS_QUEUED || $delivery->attempted_at !== null) {
                return false;
            }
            if (! $note->isApproved()) {
                $this->markFailed($delivery, 'The credit note is no longer approved and active.');

                return false;
            }
            $delivery->update(['attempted_at' => now()]);

            return true;
        });
        if (! $claimed) {
            return;
        }

        try {
            // The durable claim survives a send failure. The note lock prevents a
            // concurrent void from completing while its valid original is sent.
            DB::transaction(function () use ($request, $archives): void {
                $note = $this->lockNote($request->credit_note_id);
                $delivery = $this->lockDelivery();
                if ($delivery->status !== CreditNoteDelivery::STATUS_QUEUED) {
                    return;
                }
                if (! $note->isApproved()) {
                    $this->markFailed($delivery, 'The credit note is no longer approved and active.');

                    return;
                }
                $archive = DocumentArchive::query()->where('school_id', $this->schoolId)
                    ->where('document_type', 'credit_note')->where('document_id', $note->id)
                    ->findOrFail($delivery->document_archive_id);
                Mail::to($delivery->recipient)->sendNow(new CreditNoteIssuedMail(
                    $delivery->payload,
                    base64_encode($archives->bytes($archive)),
                ));
                $delivery->update(['status' => CreditNoteDelivery::STATUS_SENT, 'sent_at' => now(), 'last_error' => null]);
            });
        } catch (Throwable $exception) {
            $this->failed($exception);
            report($exception);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->assertTenant();
        $request = CreditNoteDelivery::query()->where('school_id', $this->schoolId)->find($this->deliveryId);
        if ($request === null) {
            return;
        }
        DB::transaction(function () use ($request): void {
            $this->lockNote($request->credit_note_id);
            $delivery = $this->lockDelivery();
            if ($delivery->status === CreditNoteDelivery::STATUS_QUEUED) {
                $this->markFailed($delivery, 'Delivery could not be confirmed. Check with the recipient before sending again.');
            }
        });
    }

    private function assertTenant(): void
    {
        $tenant = Tenant::current();
        if (! $tenant instanceof School || $tenant->id !== $this->schoolId) {
            throw new DomainException('This delivery does not belong to the current organisation.');
        }
    }

    private function lockNote(int $noteId): CreditNote
    {
        School::query()->whereKey($this->schoolId)->lockForUpdate()->firstOrFail();

        return CreditNote::query()->where('school_id', $this->schoolId)->lockForUpdate()->findOrFail($noteId);
    }

    private function lockDelivery(): CreditNoteDelivery
    {
        return CreditNoteDelivery::query()->where('school_id', $this->schoolId)->lockForUpdate()->findOrFail($this->deliveryId);
    }

    private function markFailed(CreditNoteDelivery $delivery, string $message): void
    {
        $delivery->update(['status' => CreditNoteDelivery::STATUS_FAILED, 'failed_at' => now(), 'last_error' => $message]);
    }
}
