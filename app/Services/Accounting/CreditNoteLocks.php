<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use DomainException;

final class CreditNoteLocks
{
    public function school(int $schoolId): School
    {
        $school = School::current();
        if (! $school instanceof School || $school->id !== $schoolId) {
            throw new DomainException('Select the credit note organisation before continuing.');
        }

        return OrganisationCurrency::lock($schoolId);
    }

    public function invoice(Invoice $invoice): Invoice
    {
        return Invoice::query()->where('school_id', $invoice->school_id)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
    }

    public function note(CreditNote $note, int $expectedRevision): CreditNote
    {
        $fresh = CreditNote::query()->where('school_id', $note->school_id)->whereKey($note->id)->lockForUpdate()->firstOrFail();
        if ($fresh->revision !== $expectedRevision) {
            throw new DomainException('This credit note has changed. Refresh it before continuing.');
        }

        return $fresh;
    }
}
