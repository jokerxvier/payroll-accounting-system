<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Events\Accounting\CreditNoteChanged;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Services\Accounting\CreditNoteCalculator;
use App\Services\Accounting\CreditNoteEligibility;
use App\Services\Accounting\CreditNoteHistory;
use App\Services\Accounting\CreditNoteLineWriter;
use App\Services\Accounting\CreditNoteLocks;
use App\Services\Accounting\InternalDocumentNumberAllocator;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CreateCreditNoteDraft
{
    public function __construct(
        private readonly CreditNoteLocks $locks,
        private readonly CreditNoteEligibility $eligibility,
        private readonly CreditNoteCalculator $calculator,
        private readonly CreditNoteHistory $history,
        private readonly CreditNoteLineWriter $writer,
        private readonly InternalDocumentNumberAllocator $numbers,
    ) {}

    /** @param array{issue_date: string, amount_centavos: int, reason: string, source_invoice_line_ids?: list<int>} $data */
    public function execute(Invoice $source, array $data, int $actorUserId): CreditNote
    {
        return DB::transaction(function () use ($source, $data, $actorUserId): CreditNote {
            $school = $this->locks->school($source->school_id);
            $source = $this->locks->invoice($source);
            $evidence = $this->eligibility->assertSource($source);
            $date = CarbonImmutable::parse($data['issue_date'])->startOfDay();
            $this->history->assertDateNotBeforeActivity($source, $date);
            if (trim($data['reason']) === '') {
                throw new DomainException('A credit reason is required.');
            }
            $lines = $this->calculator->calculate($source, $data['amount_centavos'], $data['source_invoice_line_ids'] ?? []);
            $note = CreditNote::create(['school_id' => $source->school_id, 'source_invoice_id' => $source->id, 'contact_id' => $source->contact_id, 'currency' => $source->currency, 'currency_display' => $school->currency_display, 'number' => $this->numbers->allocate('credit_note', $date), 'issue_date' => $date, 'reason' => trim($data['reason']), 'receivable_account_id' => $evidence['receivable_account_id'], 'created_by' => $actorUserId]);
            $this->writer->replace($note, $lines);
            CreditNoteChanged::dispatch($note->id, $note->school_id, 'created');

            return $note->refresh();
        });
    }
}
