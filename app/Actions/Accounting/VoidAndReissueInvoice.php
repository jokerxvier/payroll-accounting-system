<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Services\Accounting\InvoiceReissueRules;
use App\Services\OrganisationCurrency;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class VoidAndReissueInvoice
{
    public function __construct(
        private readonly VoidInvoice $void,
        private readonly CreateInvoiceDraft $draft,
        private readonly InvoiceReissueRules $rules,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(Invoice $source, array $data, int $actorUserId): Invoice
    {
        if ($source->school_id !== School::current()?->id) {
            throw new DomainException('The invoice does not belong to the selected organisation.');
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw new DomainException('Enter a reason of up to 255 characters for replacing this invoice.');
        }
        if (! is_string($data['reversal_date'] ?? null)
            || ! CarbonImmutable::hasFormat($data['reversal_date'], 'Y-m-d')) {
            throw new DomainException('Choose a valid void date.');
        }
        if (! empty($data['repeat']) || ! empty($data['recurrence'])) {
            throw new DomainException('A replacement does not create another recurring schedule.');
        }

        return DB::transaction(function () use ($source, $data, $actorUserId, $reason): Invoice {
            OrganisationCurrency::lock($source->school_id);
            $source = Invoice::query()->where('school_id', $source->school_id)->lockForUpdate()->findOrFail($source->id);
            $refusal = $this->rules->refusal($source);
            if ($refusal !== null) {
                throw new DomainException($refusal);
            }

            $source->load('journalEntry');
            $reversalDate = CarbonImmutable::parse($data['reversal_date']);
            $earliest = max($source->issue_date->toDateString(), $source->journalEntry?->date->toDateString() ?? $source->issue_date->toDateString());
            if ($reversalDate->toDateString() < $earliest) {
                throw new DomainException('The void date cannot precede the original invoice or ledger posting date.');
            }

            $this->void->execute($source, $actorUserId, $reason, $reversalDate);

            $data['type'] = Invoice::TYPE_SALES;
            $replacement = $this->draft->execute($data, (array) $data['lines'], [
                'currency' => $source->currency,
                'replaces_invoice_id' => $source->id,
                'reissue_reason' => $reason,
            ]);

            // Keep the original student snapshot when the reviewed invoice is
            // still for the same student; a changed student gets a new snapshot.
            if ($replacement->lms_student_id === $source->lms_student_id) {
                $replacement->forceFill(['student_name' => $source->student_name])->save();
            }

            return $replacement->refresh();
        });
    }
}
