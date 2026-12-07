<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Jobs\Accounting\DeliverContactStatementEmail;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementArchive;
use App\Models\Pas\ContactStatementDelivery;
use App\Models\Pas\School;
use App\Services\Accounting\ContactStatementDocuments;
use DomainException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class SendContactStatementEmail
{
    public function __construct(private readonly ContactStatementDocuments $documents) {}

    public function execute(ContactStatement $statement, string $recipient, int $actorUserId, string $idempotencyKey): ContactStatementDelivery
    {
        $school = School::current();
        if (! $school instanceof School || ! $statement->exists || $statement->school_id !== $school->id) {
            throw new DomainException('This statement does not belong to the current organisation.');
        }
        $recipient = trim($recipient);
        Validator::make(['recipient' => $recipient, 'idempotency_key' => $idempotencyKey], [
            'recipient' => ['required', 'email:rfc', 'max:254'], 'idempotency_key' => ['required', 'uuid'],
        ])->validate();

        $delivery = DB::transaction(function () use ($school, $statement, $recipient, $actorUserId, $idempotencyKey): ContactStatementDelivery {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $current = ContactStatement::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($statement->id);
            $existing = ContactStatementDelivery::query()->where('school_id', $school->id)
                ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->contact_statement_id !== $current->id || $existing->recipient !== $recipient) {
                    throw new DomainException('This send request was already used for a different statement or recipient.');
                }

                return $existing;
            }
            if (ContactStatementDelivery::query()->where('school_id', $school->id)->where('contact_statement_id', $current->id)
                ->whereIn('status', [ContactStatementDelivery::STATUS_QUEUED, ContactStatementDelivery::STATUS_SENDING])->exists()) {
                throw new DomainException('A statement email is already queued or sending. Wait for its result before sending again.');
            }
            $this->documents->bytes($current, 'pdf');
            $payload = [...$this->documents->metadata($current), 'filename' => $this->documents->filename($current, 'pdf')];
            $archive = ContactStatementArchive::query()->where('school_id', $school->id)->where('contact_statement_id', $current->id)->lockForUpdate()->firstOrFail();
            $delivery = ContactStatementDelivery::query()->create([
                'school_id' => $school->id, 'contact_statement_id' => $current->id, 'contact_statement_archive_id' => $archive->id,
                'requested_by_user_id' => $actorUserId, 'idempotency_key' => $idempotencyKey,
                'recipient' => $recipient, 'payload' => $payload,
                'status' => ContactStatementDelivery::STATUS_QUEUED, 'queued_at' => now(),
            ]);
            $job = new DeliverContactStatementEmail($school->id, $current->id, $delivery->id);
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

        return ContactStatementDelivery::query()->where('school_id', $school->id)
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->findOrFail($delivery->id);
    }
}
