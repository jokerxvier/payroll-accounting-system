<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Events\Accounting\CreditNoteChanged;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Services\Accounting\AccountingPeriodGuard;
use App\Services\Accounting\CreditNoteHistory;
use App\Services\Accounting\CreditNoteLocks;
use App\Services\Accounting\InvoiceBalanceService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class ReverseCreditNoteAllocation
{
    public function __construct(
        private readonly CreditNoteLocks $locks,
        private readonly CreditNoteHistory $history,
        private readonly AccountingPeriodGuard $periods,
        private readonly InvoiceBalanceService $balances,
    ) {}

    public function execute(CreditNote $note, CreditNoteAllocation $allocation, CarbonImmutable $date, string $reason, int $actorUserId): CreditNote
    {
        return DB::transaction(function () use ($note, $allocation, $date, $reason, $actorUserId): CreditNote {
            $this->locks->school($note->school_id);
            $note = $this->locks->note($note, $note->revision);
            if (! $note->isApproved() || trim($reason) === '') {
                throw new DomainException('An issued credit and reversal reason are required.');
            }
            $allocation = $note->allocations()->whereKey($allocation->id)->lockForUpdate()->firstOrFail();
            if ($allocation->reversal_date !== null) {
                throw new DomainException('This allocation has already been reversed.');
            }
            $invoice = $this->locks->invoice($allocation->invoice()->firstOrFail());
            $this->history->assertForNote($note, $date);
            $this->history->assertDateNotBeforeActivity($invoice, $date);
            $this->periods->resolveOpenPeriodFor($date);
            $allocation->forceFill(['reversal_date' => $date, 'reversed_by' => $actorUserId, 'reversed_at' => now(), 'reversal_reason' => trim($reason)])->save();
            $this->balances->recompute($invoice);
            $note->forceFill(['revision' => $note->revision + 1])->save();
            CreditNoteChanged::dispatch($note->id, $note->school_id, 'allocation_reversed');

            return $note->refresh();
        });
    }
}
