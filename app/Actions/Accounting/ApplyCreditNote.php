<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Events\Accounting\CreditNoteChanged;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\Invoice;
use App\Services\Accounting\AccountingPeriodGuard;
use App\Services\Accounting\CreditNoteEligibility;
use App\Services\Accounting\CreditNoteHistory;
use App\Services\Accounting\CreditNoteLocks;
use App\Services\Accounting\InvoiceBalanceService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class ApplyCreditNote
{
    public function __construct(
        private readonly CreditNoteLocks $locks,
        private readonly CreditNoteEligibility $eligibility,
        private readonly CreditNoteHistory $history,
        private readonly InvoiceBalanceService $balances,
        private readonly AccountingPeriodGuard $periods,
    ) {}

    public function execute(CreditNote $note, Invoice $target, int $amount, CarbonImmutable $date, int $actorUserId): CreditNote
    {
        return DB::transaction(function () use ($note, $target, $amount, $date, $actorUserId): CreditNote {
            $this->locks->school($note->school_id);
            $note = $this->locks->note($note, $note->revision);
            if (! $note->isApproved() || $note->journalEntry?->isReversible() !== true) {
                throw new DomainException('Only an issued, unreversed credit can be applied.');
            }
            if ($target->school_id !== $note->school_id) {
                throw new DomainException('Credit and invoice must belong to the same organisation.');
            }
            $target = $this->locks->invoice($target);
            $evidence = $this->eligibility->assertSource($target);
            if ($target->contact_id !== $note->contact_id || $target->currency !== $note->currency || $evidence['receivable_account_id'] !== $note->receivable_account_id) {
                throw new DomainException('Apply credit only to the same payer, currency and original receivable account.');
            }
            $this->history->assertForNote($note, $date);
            $this->history->assertDateNotBeforeActivity($target, $date);
            $this->periods->resolveOpenPeriodFor($date);
            if ($amount <= 0 || $amount > $note->availableCentavos() || $amount > $this->balances->remainingCentavosFor($target)) {
                throw new DomainException('The allocation exceeds the available credit or the invoice amount due.');
            }
            CreditNoteAllocation::create(['school_id' => $note->school_id, 'currency' => $note->currency, 'credit_note_id' => $note->id, 'invoice_id' => $target->id, 'amount_centavos' => $amount, 'allocation_date' => $date, 'created_by' => $actorUserId]);
            $this->balances->recompute($target);
            $note->forceFill(['revision' => $note->revision + 1])->save();
            CreditNoteChanged::dispatch($note->id, $note->school_id, 'allocated');

            return $note->refresh();
        });
    }
}
