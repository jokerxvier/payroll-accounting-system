<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\CreditNote;
use App\Models\Pas\School;
use DomainException;

final class CreditNoteReissueRules
{
    public function __construct(private readonly CreditNoteEligibility $eligibility) {}

    public function refusal(CreditNote $note): ?string
    {
        if ($note->school_id !== School::current()?->id) {
            return 'Select the credit note organisation before continuing.';
        }
        if (! $note->isApproved()) {
            return 'Only an issued credit note can be voided and reissued.';
        }
        if ($note->replacementCreditNote()->exists()) {
            return 'This credit note already has a replacement. Open that replacement instead.';
        }
        if (! $note->journalEntry()->first()?->isReversible()) {
            return 'The credit posting is missing or already reversed.';
        }
        $source = $note->sourceInvoice()->first();
        if ($source === null) {
            return 'The original invoice is unavailable.';
        }
        try {
            $this->eligibility->assertSource($source);
        } catch (DomainException $error) {
            return $error->getMessage();
        }

        return null;
    }
}
