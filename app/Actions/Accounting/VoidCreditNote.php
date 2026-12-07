<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Events\Accounting\CreditNoteChanged;
use App\Models\Pas\CreditNote;
use App\Services\Accounting\CreditNoteHistory;
use App\Services\Accounting\CreditNoteLocks;
use App\Services\Accounting\InvoiceBalanceService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class VoidCreditNote
{
    public function __construct(
        private readonly CreditNoteLocks $locks,
        private readonly CreditNoteHistory $history,
        private readonly ReverseJournalEntry $reverse,
        private readonly InvoiceBalanceService $balances,
    ) {}

    public function execute(CreditNote $note, int $actorUserId, string $reason, CarbonImmutable $date): CreditNote
    {
        return DB::transaction(function () use ($note, $actorUserId, $reason, $date): CreditNote {
            $this->locks->school($note->school_id);
            $note = $this->locks->note($note, $note->revision);
            if (! $note->isApproved() || trim($reason) === '') {
                throw new DomainException('An issued credit and a cancellation reason are required.');
            }
            $this->history->assertForNote($note, $date);
            $this->history->assertDateNotBeforeActivity($note->sourceInvoice()->firstOrFail(), $date);
            $entry = $note->journalEntry()->lockForUpdate()->first();
            if ($entry === null || ! $entry->isReversible()) {
                throw new DomainException('The credit posting is missing or already reversed.');
            }
            $allocations = $note->allocations()->whereNull('reversal_date')->with('invoice')->orderBy('invoice_id')->get();
            foreach ($allocations as $allocation) {
                $invoice = $this->locks->invoice($allocation->invoice()->firstOrFail());
                $this->history->assertDateNotBeforeActivity($invoice, $date);
                $allocation->forceFill(['reversal_date' => $date, 'reversed_by' => $actorUserId, 'reversal_reason' => trim($reason), 'reversed_at' => now()])->save();
                $this->balances->recompute($invoice);
            }
            $this->reverse->execute($entry, $actorUserId, $date, $reason, fromDocument: true);
            $note->forceFill(['status' => CreditNote::STATUS_VOIDED, 'voided_by' => $actorUserId, 'voided_at' => now(), 'void_date' => $date, 'void_reason' => trim($reason), 'revision' => $note->revision + 1])->save();
            CreditNoteChanged::dispatch($note->id, $note->school_id, 'voided');

            return $note->refresh();
        });
    }
}
