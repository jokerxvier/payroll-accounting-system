<?php

declare(strict_types=1);

namespace App\Jobs\Accounting;

use App\Mail\ContactStatementIssuedMail;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementArchive;
use App\Models\Pas\ContactStatementDelivery;
use App\Models\Pas\School;
use App\Services\Accounting\ContactStatementDocuments;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Multitenancy\Jobs\TenantAware;
use Throwable;

final class DeliverContactStatementEmail implements ShouldQueue, TenantAware
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $schoolId,
        public readonly int $statementId,
        public readonly int $deliveryId,
    ) {}

    public function handle(ContactStatementDocuments $documents): void
    {
        $claimed = DB::transaction(function (): bool {
            [, $delivery] = $this->lockContext();
            if ($delivery->status !== ContactStatementDelivery::STATUS_QUEUED || $delivery->attempted_at !== null) {
                return false;
            }
            $delivery->update(['status' => ContactStatementDelivery::STATUS_SENDING, 'attempted_at' => now()]);

            return true;
        });
        if (! $claimed) {
            return;
        }

        try {
            // Commit the claim before transport handoff: a retried worker must
            // never send again when a previous delivery result is uncertain.
            DB::transaction(function () use ($documents): void {
                [$statement, $delivery] = $this->lockContext();
                if ($delivery->status !== ContactStatementDelivery::STATUS_SENDING) {
                    return;
                }
                ContactStatementArchive::query()->where('school_id', $this->schoolId)->where('contact_statement_id', $this->statementId)
                    ->lockForUpdate()->findOrFail($delivery->contact_statement_archive_id);
                Mail::to($delivery->recipient)->sendNow(new ContactStatementIssuedMail(
                    $delivery->payload, base64_encode($documents->bytes($statement, 'pdf')),
                ));
                $delivery->update(['status' => ContactStatementDelivery::STATUS_SENT, 'sent_at' => now(), 'last_error' => null]);
            });
        } catch (Throwable $exception) {
            $this->failed($exception);
            report($exception);
        }
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function (): void {
            [, $delivery] = $this->lockContext();
            if (! in_array($delivery->status, [ContactStatementDelivery::STATUS_QUEUED, ContactStatementDelivery::STATUS_SENDING], true)) {
                return;
            }
            $delivery->update([
                'status' => ContactStatementDelivery::STATUS_FAILED, 'failed_at' => now(),
                'last_error' => $delivery->attempted_at === null
                    ? 'The message could not be queued. Please create a new send request.'
                    : 'Delivery could not be confirmed. Check with the recipient before sending again.',
            ]);
        });
    }

    /** @return array{ContactStatement, ContactStatementDelivery} */
    private function lockContext(): array
    {
        $school = School::current();
        if (! $school instanceof School || $school->id !== $this->schoolId) {
            throw new DomainException('This delivery does not belong to the current organisation.');
        }
        School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
        $statement = ContactStatement::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($this->statementId);
        $delivery = ContactStatementDelivery::query()->where('school_id', $school->id)->where('contact_statement_id', $statement->id)
            ->lockForUpdate()->findOrFail($this->deliveryId);

        return [$statement, $delivery];
    }
}
