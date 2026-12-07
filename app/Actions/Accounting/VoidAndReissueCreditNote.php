<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Pas\CreditNote;
use App\Services\Accounting\CreditNoteLocks;
use App\Services\Accounting\CreditNoteReissueRules;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class VoidAndReissueCreditNote
{
    public function __construct(
        private readonly CreditNoteLocks $locks,
        private readonly CreditNoteReissueRules $rules,
        private readonly VoidCreditNote $void,
        private readonly CreateCreditNoteDraft $draft,
    ) {}

    /** @param array{issue_date: string, amount_centavos: int, reason: string, source_invoice_line_ids?: list<int>} $data */
    public function execute(CreditNote $original, array $data, int $actorUserId, int $expectedRevision, string $reason, CarbonImmutable $voidDate): CreditNote
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 2000) {
            throw new DomainException('Enter a reason of up to 2000 characters for replacing this credit note.');
        }
        if (CarbonImmutable::parse($data['issue_date'])->startOfDay()->lessThan($voidDate->startOfDay())) {
            throw new DomainException('The replacement issue date cannot precede the void date.');
        }

        return DB::transaction(function () use ($original, $data, $actorUserId, $expectedRevision, $reason, $voidDate): CreditNote {
            $this->locks->school($original->school_id);
            $original = $this->locks->note($original, $expectedRevision);
            if (($refusal = $this->rules->refusal($original)) !== null) {
                throw new DomainException($refusal);
            }

            $source = $this->locks->invoice($original->sourceInvoice()->firstOrFail());
            $this->void->execute($original, $actorUserId, $reason, $voidDate);
            $replacement = $this->draft->execute($source, $data, $actorUserId);
            $replacement->forceFill([
                'replaces_credit_note_id' => $original->id,
                'reissue_reason' => $reason,
            ])->save();

            return $replacement->refresh();
        });
    }
}
