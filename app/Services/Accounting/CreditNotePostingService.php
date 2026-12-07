<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Actions\Accounting\PostJournalEntry;
use App\Models\Pas\CreditNote;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\JournalEntryLine;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CreditNotePostingService
{
    public function __construct(private readonly PostJournalEntry $poster) {}

    public function post(CreditNote $note, int $actorUserId): JournalEntry
    {
        if (DB::transactionLevel() === 0) {
            throw new DomainException('Credit posting must be part of the atomic approval transaction.');
        }
        if (! $note->isDraft() || $note->journal_entry_id !== null || $note->total_centavos <= 0) {
            throw new DomainException('Only an unposted draft credit can be posted.');
        }
        $buckets = [$note->receivable_account_id => -$note->total_centavos];
        foreach ($note->lines()->get() as $line) {
            $buckets[$line->account_id] = ($buckets[$line->account_id] ?? 0) + $line->net_centavos;
            if ($line->tax_centavos !== 0) {
                if ($line->tax_account_id === null) {
                    throw new DomainException('The original tax posting account is required.');
                }
                $buckets[$line->tax_account_id] = ($buckets[$line->tax_account_id] ?? 0) + $line->tax_centavos;
            }
        }
        if (array_sum($buckets) !== 0) {
            throw new DomainException('Credit-note lines do not reconcile to the total.');
        }
        $entry = JournalEntry::create(['school_id' => $note->school_id, 'currency' => $note->currency, 'date' => $note->issue_date, 'reference' => $note->number, 'narration' => 'Credit note '.$note->number.' — '.$note->reason, 'status' => JournalEntry::STATUS_DRAFT, 'source_type' => CreditNote::class, 'source_id' => $note->id]);
        $lineNumber = 1;
        foreach ($buckets as $accountId => $amount) {
            if ($amount === 0) {
                continue;
            }
            JournalEntryLine::create(['school_id' => $note->school_id, 'currency' => $note->currency, 'journal_entry_id' => $entry->id, 'line_number' => $lineNumber++, 'account_id' => $accountId, 'debit_centavos' => max(0, $amount), 'credit_centavos' => max(0, -$amount), 'description' => $note->reason]);
        }
        $posted = $this->poster->execute($entry, $actorUserId);
        $note->forceFill(['journal_entry_id' => $posted->id])->save();

        return $posted;
    }
}
