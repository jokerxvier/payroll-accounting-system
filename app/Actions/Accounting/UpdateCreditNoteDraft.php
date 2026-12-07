<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Events\Accounting\CreditNoteChanged;
use App\Models\Pas\CreditNote;
use App\Services\Accounting\CreditNoteCalculator;
use App\Services\Accounting\CreditNoteHistory;
use App\Services\Accounting\CreditNoteLineWriter;
use App\Services\Accounting\CreditNoteLocks;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class UpdateCreditNoteDraft
{
    public function __construct(
        private readonly CreditNoteLocks $locks,
        private readonly CreditNoteCalculator $calculator,
        private readonly CreditNoteHistory $history,
        private readonly CreditNoteLineWriter $writer,
    ) {}

    /** @param array{issue_date: string, amount_centavos: int, reason: string, source_invoice_line_ids?: list<int>} $data */
    public function execute(CreditNote $note, array $data, int $expectedRevision): CreditNote
    {
        return DB::transaction(function () use ($note, $data, $expectedRevision): CreditNote {
            $this->locks->school($note->school_id);
            $note = $this->locks->note($note, $expectedRevision);
            if (! $note->isDraft()) {
                throw new DomainException('Only draft credit notes can be edited.');
            }
            if (trim($data['reason']) === '') {
                throw new DomainException('A credit reason is required.');
            }
            $source = $this->locks->invoice($note->sourceInvoice()->firstOrFail());
            $date = CarbonImmutable::parse($data['issue_date'])->startOfDay();
            $this->history->assertDateNotBeforeActivity($source, $date);
            $lines = $this->calculator->calculate($source, $data['amount_centavos'], $data['source_invoice_line_ids'] ?? []);
            $note->forceFill(['issue_date' => $date, 'reason' => trim($data['reason']), 'revision' => $note->revision + 1])->save();
            $this->writer->replace($note, $lines);
            CreditNoteChanged::dispatch($note->id, $note->school_id, 'updated');

            return $note->refresh();
        });
    }
}
