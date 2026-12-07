<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Events\Accounting\CreditNoteChanged;
use App\Models\Pas\CreditNote;
use App\Services\Accounting\CreditNoteCalculator;
use App\Services\Accounting\CreditNoteEligibility;
use App\Services\Accounting\CreditNoteHistory;
use App\Services\Accounting\CreditNoteLocks;
use App\Services\Accounting\CreditNotePdf;
use App\Services\Accounting\CreditNotePostingService;
use App\Services\Accounting\InvoiceBalanceService;
use DomainException;
use Illuminate\Support\Facades\DB;

final class ApproveCreditNote
{
    public function __construct(
        private readonly CreditNoteLocks $locks,
        private readonly CreditNoteEligibility $eligibility,
        private readonly CreditNoteCalculator $calculator,
        private readonly CreditNoteHistory $history,
        private readonly CreditNotePostingService $poster,
        private readonly ApplyCreditNote $allocate,
        private readonly InvoiceBalanceService $balances,
        private readonly CreditNotePdf $pdf,
    ) {}

    public function execute(CreditNote $note, int $actorUserId, int $expectedRevision): CreditNote
    {
        return DB::transaction(function () use ($note, $actorUserId, $expectedRevision): CreditNote {
            $school = $this->locks->school($note->school_id);
            $note = $this->locks->note($note, $expectedRevision);
            if (! $note->isDraft()) {
                throw new DomainException('Only a draft credit note can be approved.');
            }
            $source = $this->locks->invoice($note->sourceInvoice()->firstOrFail());
            $evidence = $this->eligibility->assertSource($source);
            if ($evidence['receivable_account_id'] !== $note->receivable_account_id || $source->contact_id !== $note->contact_id || $source->currency !== $note->currency) {
                throw new DomainException('The credit does not match the original invoice evidence.');
            }
            $this->history->assertDateNotBeforeActivity($source, $note->issue_date);
            $stored = $note->lines()->get()->keyBy('source_invoice_line_id');
            $calculated = $this->calculator->calculate($source, $note->total_centavos, array_values(array_map(intval(...), $stored->keys()->all())));
            foreach ($calculated as $line) {
                $saved = $stored->get($line['source_invoice_line_id']);
                foreach (['net_centavos', 'tax_centavos', 'total_centavos', 'account_id', 'tax_account_id'] as $field) {
                    if ($saved === null || $saved->getAttribute($field) !== $line[$field]) {
                        throw new DomainException('The remaining original charges changed. Edit and review this draft again before approval.');
                    }
                }
            }
            $this->poster->post($note, $actorUserId);
            $note->forceFill(['status' => CreditNote::STATUS_APPROVED, 'currency_display' => $school->currency_display, 'approved_by' => $actorUserId, 'approved_at' => now(), 'revision' => $note->revision + 1])->save();
            $amount = min($note->total_centavos, max(0, $this->balances->remainingCentavosFor($source)));
            if ($amount > 0) {
                $note = $this->allocate->execute($note, $source, $amount, $note->issue_date, $actorUserId);
            }
            $this->pdf->captureIssued($note);
            CreditNoteChanged::dispatch($note->id, $note->school_id, 'approved');

            return $note->refresh();
        });
    }
}
