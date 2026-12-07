<?php

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @phpstan-type Movement array{id:string,date:string,type:string,reference:string,description:string,increase_centavos:int,decrease_centavos:int,unpaid:int,credit:int,advance:int,priority:int}
 * @phpstan-type Balance array{unpaid_centavos:int,unapplied_credit_centavos:int,advance_centavos:int,net_centavos:int}
 */
final class ContactStatementCalculation
{
    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<Movement> */
    private array $events = [];

    /** @var array<int,array{model:Invoice,date:string,void:?string,total:int}> */
    private array $invoices = [];

    /** @var array<int,array{model:Payment,date:string,void:?string,total:int}> */
    private array $payments = [];

    /** @var array<int,array{model:CreditNote,date:string,void:?string,total:int}> */
    private array $credits = [];

    public function __construct(private readonly ContactStatementSources $sources, private readonly string $type, private readonly string $from, private readonly string $to) {}

    /** @return array<string,mixed> */
    public function result(): array
    {
        $this->invoiceEvents();
        $this->paymentEvents();
        $this->creditEvents();
        $this->reconciliationWarnings();
        usort($this->events, fn (array $a, array $b): int => [$a['date'], $a['priority'], $a['id']] <=> [$b['date'], $b['priority'], $b['id']]);
        $opening = $this->balances($this->from, false);
        $closing = $this->balances($this->to, true);
        $running = $opening['net_centavos'];
        $activity = [];
        foreach ($this->events as $event) {
            if ($event['date'] < $this->from || $event['date'] > $this->to) {
                continue;
            }
            $running += $event['increase_centavos'] - $event['decrease_centavos'];
            unset($event['unpaid'], $event['credit'], $event['advance'], $event['priority']);
            $activity[] = [...$event, 'running_balance_centavos' => $running];
        }
        $breakdown = $this->breakdown();
        $this->assertBreakdown($closing, $breakdown);
        $this->assertBreakdown($opening, $this->breakdown(CarbonImmutable::parse($this->from)->subDay()->toDateString()));
        if ($running !== $closing['net_centavos']) {
            $this->errors[] = 'Statement activity does not reconcile to its closing position.';
        }
        $contact = $this->sources->contact;
        $result = [
            'type' => $this->type, 'currency' => $this->sources->school->base_currency, 'currency_display' => $this->sources->school->currency_display,
            'contact' => ['id' => $contact->id, 'name' => $contact->name, 'code' => $contact->code, 'email' => $contact->email, 'address' => $contact->address, 'tin' => $contact->tin],
            'period' => ['from' => $this->from, 'to' => $this->to], 'opening' => $opening, 'closing' => $closing,
            'activity' => $activity, ...$breakdown,
            'blocking_errors' => array_values(array_unique($this->errors)), 'warnings' => array_values(array_unique($this->warnings)),
        ];
        $evidence = [];
        foreach (['invoices', 'payments', 'credits', 'paymentAllocations', 'creditAllocations', 'entries', 'lines', 'openingInvoices', 'openingLines'] as $key) {
            $evidence[$key] = $this->sources->{$key}->map(function (Model $model): array {
                $attributes = $model->getRawOriginal();
                ksort($attributes);

                return $attributes;
            })->values()->all();
        }
        $result['source_fingerprint'] = hash('sha256', json_encode([$result, $evidence], JSON_THROW_ON_ERROR));

        return $result;
    }

    private function invoiceEvents(): void
    {
        foreach ($this->sources->invoices as $invoice) {
            if ($invoice->is_opening_item) {
                $record = $this->openingRecord($invoice);
            } else {
                $record = $this->postedRecord($invoice, $invoice->issue_date->toDateString(), $invoice->total_centavos);
            }
            if ($record === null) {
                continue;
            }
            $this->invoices[$invoice->id] = ['model' => $invoice, ...$record];
            $reference = $invoice->number ?? 'Invoice #'.$invoice->id;
            $this->event('invoice:'.$invoice->id, $record['date'], $invoice->is_opening_item ? 'opening_item' : 'invoice', $reference,
                $invoice->is_opening_item ? 'Balance brought forward' : ($this->type === 'customer' ? 'Sales invoice' : 'Supplier bill'), $record['total'], 0, 0, 10);
            if ($record['void'] !== null) {
                $this->event('invoice_void:'.$invoice->id, $record['void'], 'invoice_void', $reference, 'Document cancellation', -$record['total'], 0, 0, 60);
            }
        }
    }

    private function paymentEvents(): void
    {
        foreach ($this->sources->payments as $payment) {
            $record = $this->postedRecord($payment, $payment->payment_date->toDateString(), $payment->amount_centavos);
            if ($record === null) {
                continue;
            }
            $this->payments[$payment->id] = ['model' => $payment, ...$record];
            $allocated = 0;
            foreach ($this->sources->paymentAllocations->where('payment_id', $payment->id) as $allocation) {
                $invoice = $this->invoices[$allocation->invoice_id] ?? null;
                if ($allocation->currency !== $payment->currency || $allocation->amount_centavos <= 0 || $invoice === null
                    || $allocation->amount_centavos > $invoice['total'] || $record['date'] < $invoice['date']
                    || ($invoice['void'] !== null && ($record['void'] === null || $record['void'] > $invoice['void']))) {
                    $this->errors[] = 'Payment #'.$payment->id.' has an allocation with incomplete or inconsistent dated invoice evidence.';
                }
                $allocated += $allocation->amount_centavos;
            }
            if ($allocated !== $payment->allocated_centavos || $allocated > $record['total']) {
                $this->errors[] = 'Payment #'.$payment->id.' allocation totals do not reconcile to its posting.';
            }
            $this->assertPaymentAllocationPosting($payment, $allocated);
            $reference = $payment->reference ?: 'PAY-'.$payment->id;
            $advance = $record['total'] - $allocated;
            $this->event('payment:'.$payment->id, $record['date'], 'payment', $reference,
                $this->type === 'customer' ? 'Customer receipt' : 'Supplier payment', -$allocated, 0, $advance, 20);
            if ($record['void'] !== null) {
                $this->event('payment_void:'.$payment->id, $record['void'], 'payment_void', $reference, 'Payment reversal', $allocated, 0, -$advance, 50);
            }
        }
        foreach ($this->sources->paymentAllocations as $allocation) {
            if (! $this->sources->payments->contains('id', $allocation->payment_id) && isset($this->invoices[$allocation->invoice_id])) {
                $this->errors[] = 'Invoice #'.$allocation->invoice_id.' has a payment allocation outside the selected contact or statement side.';
            }
        }
    }

    private function assertPaymentAllocationPosting(Payment $payment, int $allocated): void
    {
        $expected = [];
        foreach ($this->sources->paymentAllocations->where('payment_id', $payment->id) as $allocation) {
            $invoice = $this->sources->invoices->find($allocation->invoice_id);
            $controlId = $invoice === null ? null : $this->invoiceControlId($invoice);
            if ($controlId === null) {
                $this->errors[] = 'Payment #'.$payment->id.' lacks original invoice control-account evidence.';

                continue;
            }
            $expected[$controlId] = ($expected[$controlId] ?? 0) + $allocation->amount_centavos;
        }
        $prefix = (int) ($payment->fee_centavos ?? 0) > 0 ? 2 : 1;
        $remaining = $this->sources->lines->where('journal_entry_id', $payment->journal_entry_id)
            ->filter(fn ($line): bool => $line->line_number > $prefix)->sortBy('line_number')->values();
        $advance = $payment->amount_centavos - $allocated;
        if ($advance > 0) {
            $advanceLine = $remaining->pop();
            $advanceAccount = $advanceLine === null ? null : $this->sources->accounts->find($advanceLine->account_id);
            $expectedType = $payment->isReceipt() ? ChartOfAccount::TYPE_LIABILITY : ChartOfAccount::TYPE_ASSET;
            if ($advanceLine === null || $advanceAccount?->type !== $expectedType
                || ($payment->isReceipt() ? $advanceLine->credit_centavos : $advanceLine->debit_centavos) !== $advance
                || ($payment->isReceipt() ? $advanceLine->debit_centavos : $advanceLine->credit_centavos) !== 0) {
                $this->errors[] = 'Payment #'.$payment->id.' unapplied advance does not reconcile to its original posting.';
            }
        }
        $actual = [];
        foreach ($remaining as $line) {
            $amount = $payment->isReceipt() ? $line->credit_centavos - $line->debit_centavos : $line->debit_centavos - $line->credit_centavos;
            $actual[$line->account_id] = ($actual[$line->account_id] ?? 0) + $amount;
        }
        ksort($expected);
        ksort($actual);
        if ($expected !== $actual) {
            $this->errors[] = 'Payment #'.$payment->id.' invoice applications do not reconcile to the original control postings.';
        }
    }

    private function invoiceControlId(Invoice $invoice): ?int
    {
        return $invoice->is_opening_item
            ? $this->sources->openingLines->firstWhere('invoice_id', $invoice->id)?->account_id
            : $this->sources->lines->where('journal_entry_id', $invoice->journal_entry_id)->firstWhere('line_number', 1)?->account_id;
    }

    private function creditEvents(): void
    {
        foreach ($this->sources->credits as $note) {
            $record = $this->postedRecord($note, $note->issue_date->toDateString(), $note->total_centavos);
            if ($record === null) {
                continue;
            }
            if (! isset($this->invoices[$note->source_invoice_id]) || $this->invoices[$note->source_invoice_id]['date'] > $record['date']) {
                $this->errors[] = 'Credit '.$note->number.' has incomplete original invoice evidence.';
            }
            $source = $this->sources->invoices->find($note->source_invoice_id);
            if ($source === null || $this->invoiceControlId($source) !== $note->receivable_account_id) {
                $this->errors[] = 'Credit '.$note->number.' differs from its original invoice control account.';
            }
            $this->credits[$note->id] = ['model' => $note, ...$record];
            $this->event('credit:'.$note->id, $record['date'], 'credit_note', $note->number, 'Customer credit note', 0, $record['total'], 0, 30);
            if ($record['void'] !== null) {
                $this->event('credit_void:'.$note->id, $record['void'], 'credit_void', $note->number, 'Credit note cancellation', 0, -$record['total'], 0, 55);
            }
        }
        foreach ($this->sources->creditAllocations as $allocation) {
            $date = $allocation->allocation_date->toDateString();
            if ($date > $this->to) {
                continue;
            }
            $note = $this->credits[$allocation->credit_note_id] ?? null;
            $invoice = $this->invoices[$allocation->invoice_id] ?? null;
            $reversal = $allocation->reversal_date?->toDateString();
            if ($note === null || $invoice === null || $allocation->currency !== $this->sources->school->base_currency
                || $allocation->amount_centavos <= 0 || $date < $note['date'] || $date < $invoice['date']
                || $this->invoiceControlId($invoice['model']) !== $note['model']->receivable_account_id
                || ($reversal !== null && $reversal < $date)
                || ($note['void'] !== null && ($reversal === null || $reversal > $note['void']))
                || ($invoice['void'] !== null && ($reversal === null || $reversal > $invoice['void']))) {
                $this->errors[] = 'Credit allocation #'.$allocation->id.' has incomplete or inconsistent dated evidence.';

                continue;
            }
            $label = $note['model']->number.' → '.($invoice['model']->number ?? 'Invoice #'.$allocation->invoice_id);
            $this->event('allocation:'.$allocation->id, $date, 'credit_allocation', $label, 'Credit applied: '.Money::fromCentavos($allocation->amount_centavos, $allocation->currency)->toDecimalString().' '.$allocation->currency,
                -$allocation->amount_centavos, -$allocation->amount_centavos, 0, 40);
            if ($reversal !== null) {
                $this->event('allocation_void:'.$allocation->id, $reversal, 'credit_allocation_reversal', $label, 'Credit application reversed',
                    $allocation->amount_centavos, $allocation->amount_centavos, 0, 45);
            }
        }
    }

    /** @return array{date:string,void:?string,total:int}|null */
    private function postedRecord(Invoice|Payment|CreditNote $document, string $date, int $amount): ?array
    {
        $entry = $this->sources->entries->find($document->journal_entry_id);
        $reversals = $entry === null ? collect() : $this->sources->entries->where('reversal_of_entry_id', $entry->id)->where('status', JournalEntry::STATUS_POSTED)->values();
        if ($date > $this->to && ! $reversals->contains(fn ($reversal): bool => $reversal->date->toDateString() <= $this->to)) {
            return null;
        }
        if ($entry === null && $document->isDraft() && ! $this->sources->entries->contains(fn ($source): bool => $source->source_type === $document::class
            && $source->source_id === $document->id && $source->isPosted())) {
            return null;
        }
        $label = class_basename($document).' #'.$document->id;
        if ($entry === null || ! $entry->isPosted() || $entry->isReversal() || $entry->source_type !== $document::class
            || $entry->source_id !== $document->id || $entry->currency !== $this->sources->school->base_currency
            || $document->currency !== $entry->currency || $entry->date->toDateString() !== $date || $amount <= 0) {
            $this->errors[] = $label.' has missing or inconsistent original posting evidence.';

            return null;
        }
        $lines = $this->sources->lines->where('journal_entry_id', $entry->id);
        if ($lines->isEmpty() || $lines->sum('debit_centavos') !== $lines->sum('credit_centavos')
            || $lines->sum('debit_centavos') !== $entry->total_debit_centavos || $lines->sum('credit_centavos') !== $entry->total_credit_centavos) {
            $this->errors[] = $label.' original posting lines do not reconcile.';
        }
        foreach ($lines as $line) {
            if ($line->currency !== $document->currency || ! $this->sources->accounts->contains('id', $line->account_id)) {
                $this->errors[] = $label.' has a posting line outside its organisation or currency.';
            }
        }
        $first = $lines->firstWhere('line_number', 1);
        if ($document instanceof Invoice) {
            $control = $first === null ? null : ($document->isSales() ? $first->debit_centavos - $first->credit_centavos : $first->credit_centavos - $first->debit_centavos);
            if ($control !== $amount) {
                $this->errors[] = $label.' total differs from the original control posting.';
            }
        } elseif ($document instanceof Payment) {
            $fee = (int) ($document->fee_centavos ?? 0);
            $cash = $first === null ? null : ($document->isReceipt() ? $first->debit_centavos - $first->credit_centavos : $first->credit_centavos - $first->debit_centavos);
            if ($fee < 0 || $cash !== ($document->isReceipt() ? $amount - $fee : $amount + $fee) || $first->account_id !== $document->cash_account_id) {
                $this->errors[] = $label.' gross amount and cash posting do not reconcile.';
            }
            $expectedTotal = $document->isReceipt() ? $amount : $amount + $fee;
            $feeLine = $lines->firstWhere('line_number', 2);
            if ($lines->sum('debit_centavos') !== $expectedTotal || ($fee > 0 && ($feeLine === null
                || $feeLine->account_id !== $document->fee_account_id || $feeLine->debit_centavos !== $fee || $feeLine->credit_centavos !== 0))) {
                $this->errors[] = $label.' gross amount and fee evidence do not reconcile.';
            }
        } else {
            $controlLines = $lines->where('account_id', $document->receivable_account_id);
            if ($controlLines->sum('credit_centavos') - $controlLines->sum('debit_centavos') !== $amount) {
                $this->errors[] = $label.' credit total differs from the original control posting.';
            }
        }
        $void = $reversals->first()?->date->toDateString();
        if ($reversals->count() > 1 || ($entry->hasBeenReversed() && $void === null) || ($document->isVoided() && $void === null)
            || ($void !== null && $void < $date)) {
            $this->errors[] = $label.' has missing or inconsistent business-date reversal evidence.';
        }
        if ($document instanceof CreditNote && $document->void_date?->toDateString() !== $void) {
            $this->errors[] = $label.' cancellation date differs from its journal reversal.';
        }
        if ($void !== null) {
            $reversal = $reversals->first();
            if ($reversal->currency !== $entry->currency || $reversal->source_type !== $entry->source_type
                || $reversal->source_id !== $entry->source_id || $reversal->total_debit_centavos !== $entry->total_credit_centavos
                || $reversal->total_credit_centavos !== $entry->total_debit_centavos) {
                $this->errors[] = $label.' reversal identity or totals do not match the original posting.';
            }
            $reverseLines = $this->sources->lines->where('journal_entry_id', $reversal->id);
            foreach ($lines as $line) {
                $mirror = $reverseLines->firstWhere('line_number', $line->line_number);
                if ($mirror === null || $mirror->account_id !== $line->account_id || $mirror->currency !== $line->currency
                    || $mirror->debit_centavos !== $line->credit_centavos || $mirror->credit_centavos !== $line->debit_centavos) {
                    $this->errors[] = $label.' reversal lines do not mirror the original posting.';
                }
            }
            if ($reverseLines->count() !== $lines->count()) {
                $this->errors[] = $label.' reversal has an inconsistent number of posting lines.';
            }
        }

        return ['date' => $date, 'void' => $void, 'total' => $amount];
    }

    /** @return array{date:string,void:?string,total:int}|null */
    private function openingRecord(Invoice $invoice): ?array
    {
        $date = $invoice->opening_effective_date?->toDateString();
        if ($date === null && $invoice->approved_at !== null && $invoice->sent_at !== null
            && $invoice->approved_at->isSameDay($invoice->sent_at)) {
            $date = $invoice->approved_at->toDateString();
        }
        if ($date === null) {
            if ($invoice->issue_date->toDateString() <= $this->to) {
                $this->errors[] = 'Opening document #'.$invoice->id.' has no verified effective date.';
            }

            return null;
        }
        if ($this->from < $date) {
            $this->errors[] = 'Opening document #'.$invoice->id.' only establishes a brought-forward balance from '.$date.'. Earlier receipt history is unavailable.';
        }
        if ($date > $this->to) {
            return null;
        }
        if ($invoice->issue_date->toDateString() > $date || $invoice->total_centavos <= 0) {
            $this->errors[] = 'Opening document #'.$invoice->id.' has an inconsistent original date or brought-forward amount.';
        }
        $snapshots = $this->sources->entries->where('source_type', JournalEntry::SOURCE_OPENING_BALANCE)->whereNull('reversal_of_entry_id')
            ->where('status', JournalEntry::STATUS_POSTED)->filter(fn ($entry): bool => $entry->date->toDateString() === $date);
        $snapshot = $invoice->opening_journal_entry_id === null ? ($snapshots->count() === 1 ? $snapshots->first() : null) : $snapshots->find($invoice->opening_journal_entry_id);
        if ($snapshot === null || $snapshot->currency !== $invoice->currency || $invoice->currency !== $this->sources->school->base_currency) {
            $this->errors[] = 'Opening document #'.$invoice->id.' cannot be linked to a unique opening ledger snapshot.';
        } else {
            $reversal = $this->sources->entries->where('reversal_of_entry_id', $snapshot->id)->where('status', JournalEntry::STATUS_POSTED)->first();
            if (($reversal !== null && $reversal->date->toDateString() <= $this->to) || ($snapshot->hasBeenReversed() && $reversal === null)) {
                $this->errors[] = 'Opening document #'.$invoice->id.' belongs to a reversed opening snapshot and requires reconciliation.';
            }
            $openingLine = $this->sources->openingLines->firstWhere('invoice_id', $invoice->id);
            if ($openingLine === null) {
                $this->errors[] = 'Opening document #'.$invoice->id.' has no control-account evidence.';
            } else {
                if ($openingLine->currency !== $invoice->currency || $openingLine->line_net_centavos !== $invoice->total_centavos
                    || $openingLine->line_tax_centavos !== 0 || ! $this->sources->accounts->contains('id', $openingLine->account_id)) {
                    $this->errors[] = 'Opening document #'.$invoice->id.' has inconsistent brought-forward line evidence.';
                }
                $control = $this->sources->lines->where('journal_entry_id', $snapshot->id)->where('account_id', $openingLine->account_id);
                $ledger = $this->type === 'customer' ? $control->sum('debit_centavos') - $control->sum('credit_centavos') : $control->sum('credit_centavos') - $control->sum('debit_centavos');
                $items = 0;
                foreach ($this->sources->openingInvoices as $other) {
                    $otherDate = $other->opening_effective_date?->toDateString() ?? $other->approved_at?->toDateString();
                    $otherLine = $this->sources->openingLines->firstWhere('invoice_id', $other->id);
                    if ($otherDate === $date && $otherLine?->account_id === $openingLine->account_id) {
                        $items += $other->total_centavos;
                    }
                }
                if ($ledger !== $items) {
                    $this->errors[] = 'Opening documents on control account #'.$openingLine->account_id.' do not reconcile to their opening snapshot.';
                }
            }
        }
        $void = $invoice->void_date?->toDateString();
        if (($invoice->isVoided() && $void === null) || ($void !== null && $void < $date)) {
            $this->errors[] = 'Opening document #'.$invoice->id.' has no reliable business-date cancellation evidence.';
        }
        if ($void !== null && $void <= $this->to) {
            $this->errors[] = 'Opening document #'.$invoice->id.' was cancelled without an attributable ledger correction. Finance must reconcile this opening balance before issuing the statement.';
        }

        return ['date' => $date, 'void' => $void, 'total' => $invoice->total_centavos];
    }

    private function event(string $id, string $date, string $type, string $reference, string $description, int $unpaid, int $credit, int $advance, int $priority): void
    {
        $net = $unpaid - $credit - $advance;
        $this->events[] = ['id' => $id, 'date' => $date, 'type' => $type, 'reference' => $reference, 'description' => $description,
            'increase_centavos' => max(0, $net), 'decrease_centavos' => max(0, -$net), 'unpaid' => $unpaid, 'credit' => $credit, 'advance' => $advance, 'priority' => $priority];
    }

    /** @return Balance */
    private function balances(string $cutoff, bool $inclusive): array
    {
        $balance = ['unpaid_centavos' => 0, 'unapplied_credit_centavos' => 0, 'advance_centavos' => 0, 'net_centavos' => 0];
        foreach ($this->events as $event) {
            if ($event['date'] > $cutoff || (! $inclusive && $event['date'] === $cutoff)) {
                continue;
            }
            $balance['unpaid_centavos'] += $event['unpaid'];
            $balance['unapplied_credit_centavos'] += $event['credit'];
            $balance['advance_centavos'] += $event['advance'];
        }
        $balance['net_centavos'] = $balance['unpaid_centavos'] - $balance['unapplied_credit_centavos'] - $balance['advance_centavos'];

        return $balance;
    }

    /** @return array{invoices:list<array<string,mixed>>,credits:list<array<string,mixed>>,advances:list<array<string,mixed>>} */
    private function breakdown(?string $cutoff = null): array
    {
        $cutoff ??= $this->to;
        $invoices = [];
        $credits = [];
        $advances = [];
        foreach ($this->invoices as $record) {
            if (! $this->active($record['date'], $record['void'], $cutoff)) {
                continue;
            }
            $invoice = $record['model'];
            $paid = 0;
            $credited = 0;
            foreach ($this->sources->paymentAllocations->where('invoice_id', $invoice->id) as $allocation) {
                $payment = $this->payments[$allocation->payment_id] ?? null;
                if ($payment !== null && $this->active($payment['date'], $payment['void'], $cutoff)) {
                    $paid += $allocation->amount_centavos;
                }
            }
            foreach ($this->sources->creditAllocations->where('invoice_id', $invoice->id) as $allocation) {
                $note = $this->credits[$allocation->credit_note_id] ?? null;
                if ($note !== null && $this->active($note['date'], $note['void'], $cutoff) && $this->active($allocation->allocation_date->toDateString(), $allocation->reversal_date?->toDateString(), $cutoff)) {
                    $credited += $allocation->amount_centavos;
                }
            }
            $due = $record['total'] - $paid - $credited;
            if ($due < 0) {
                $this->errors[] = 'Invoice #'.$invoice->id.' is over-settled at the selected cutoff.';
            }
            if ($due !== 0) {
                $invoices[] = ['id' => $invoice->id, 'number' => $invoice->number, 'issue_date' => $invoice->issue_date->toDateString(), 'due_date' => $invoice->due_date?->toDateString(), 'original_centavos' => $record['total'], 'paid_centavos' => $paid, 'credited_centavos' => $credited, 'due_centavos' => $due, 'is_opening_item' => $invoice->is_opening_item];
            }
        }
        foreach ($this->credits as $record) {
            if (! $this->active($record['date'], $record['void'], $cutoff)) {
                continue;
            }
            $note = $record['model'];
            $applied = 0;
            foreach ($this->sources->creditAllocations->where('credit_note_id', $note->id) as $allocation) {
                if ($this->active($allocation->allocation_date->toDateString(), $allocation->reversal_date?->toDateString(), $cutoff)) {
                    $applied += $allocation->amount_centavos;
                }
            }
            $available = $record['total'] - $applied;
            if ($available < 0) {
                $this->errors[] = 'Credit '.$note->number.' is over-applied at the selected cutoff.';
            }
            if ($available !== 0) {
                $credits[] = ['id' => $note->id, 'number' => $note->number, 'issue_date' => $record['date'], 'total_centavos' => $record['total'], 'applied_centavos' => $applied, 'available_centavos' => $available];
            }
        }
        foreach ($this->payments as $record) {
            if (! $this->active($record['date'], $record['void'], $cutoff)) {
                continue;
            }
            $payment = $record['model'];
            $amount = $record['total'] - $this->sources->paymentAllocations->where('payment_id', $payment->id)->sum('amount_centavos');
            if ($amount !== 0) {
                $advances[] = ['payment_id' => $payment->id, 'reference' => $payment->reference, 'payment_date' => $record['date'], 'amount_centavos' => $amount];
            }
        }

        return ['invoices' => $invoices, 'credits' => $credits, 'advances' => $advances];
    }

    private function active(string $date, ?string $void, string $cutoff): bool
    {
        return $date <= $cutoff && ($void === null || $void > $cutoff);
    }

    /** @param Balance $balance
     * @param  array{invoices:list<array<string,mixed>>,credits:list<array<string,mixed>>,advances:list<array<string,mixed>>}  $details
     */
    private function assertBreakdown(array $balance, array $details): void
    {
        if ($balance['unpaid_centavos'] !== array_sum(array_column($details['invoices'], 'due_centavos'))
            || $balance['unapplied_credit_centavos'] !== array_sum(array_column($details['credits'], 'available_centavos'))
            || $balance['advance_centavos'] !== array_sum(array_column($details['advances'], 'amount_centavos'))) {
            $this->errors[] = 'Statement opening or closing balances do not reconcile to the dated document breakdown.';
        }
    }

    private function reconciliationWarnings(): void
    {
        $systems = $this->type === 'customer' ? [ChartOfAccount::SYSTEM_AR_CONTROL, ChartOfAccount::SYSTEM_CUSTOMER_ADVANCES] : [ChartOfAccount::SYSTEM_AP_CONTROL, ChartOfAccount::SYSTEM_SUPPLIER_ADVANCES];
        $accountIds = $this->sources->accounts->whereIn('system_code', $systems)->modelKeys();
        $override = $this->type === 'customer' ? $this->sources->contact->receivable_account_id : $this->sources->contact->payable_account_id;
        if ($override !== null) {
            $accountIds[] = $override;
        }
        foreach ($this->sources->entries as $entry) {
            if (! $entry->isPosted() || $entry->date->toDateString() > $this->to || ($entry->source_type !== null && ! $entry->isOpeningBalance())) {
                continue;
            }
            foreach ($this->sources->lines->where('journal_entry_id', $entry->id) as $line) {
                if (in_array($line->account_id, $accountIds, true)) {
                    $this->warnings[] = 'Unattributed ledger openings or adjustments exist on this statement side. They are not assigned to this contact; Finance should reconcile the control accounts separately.';
                    break;
                }
            }
        }
    }
}
