<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\Invoice;
use App\Models\Pas\PaymentAllocation;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CreditNoteHistory
{
    public function assertDateNotBeforeActivity(Invoice $invoice, CarbonImmutable $date): void
    {
        $this->assertAtLeast($date, $invoice->issue_date);
        $lock = DB::transactionLevel() > 0;
        $notes = CreditNote::query()->where('source_invoice_id', $invoice->id)->whereIn('status', [CreditNote::STATUS_APPROVED, CreditNote::STATUS_VOIDED])
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        foreach ($notes as $note) {
            $this->assertForNote($note, $date);
        }
        foreach (CreditNoteAllocation::query()->where('invoice_id', $invoice->id)->when($lock, fn ($query) => $query->lockForUpdate())->get() as $allocation) {
            $this->assertAtLeast($date, $allocation->allocation_date);
            $this->assertAtLeast($date, $allocation->reversal_date);
        }
        foreach (PaymentAllocation::query()->where('invoice_id', $invoice->id)->when($lock, fn ($query) => $query->lockForUpdate())->with([
            'payment' => fn ($query) => $query->when($lock, fn ($query) => $query->lockForUpdate()),
            'payment.journalEntry' => fn ($query) => $query->when($lock, fn ($query) => $query->lockForUpdate()),
            'payment.journalEntry.reversalEntries' => fn ($query) => $query->when($lock, fn ($query) => $query->lockForUpdate()),
        ])->get() as $allocation) {
            $payment = $allocation->payment;
            if ($payment === null || $payment->isDraft()) {
                continue;
            }
            $this->assertAtLeast($date, $payment->payment_date);
            foreach ($payment->journalEntry->reversalEntries ?? [] as $reversal) {
                $this->assertAtLeast($date, $reversal->date);
            }
        }
    }

    public function assertForNote(CreditNote $note, CarbonImmutable $date): void
    {
        $this->assertAtLeast($date, $note->issue_date);
        $this->assertAtLeast($date, $note->void_date);
        foreach ($note->allocations()->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->get() as $allocation) {
            $this->assertAtLeast($date, $allocation->allocation_date);
            $this->assertAtLeast($date, $allocation->reversal_date);
        }
    }

    private function assertAtLeast(CarbonImmutable $date, ?CarbonImmutable $activity): void
    {
        if ($activity !== null && $date->startOfDay()->lessThan($activity->startOfDay())) {
            throw new DomainException('The business date cannot precede existing invoice, payment, credit or reversal activity.');
        }
    }
}
