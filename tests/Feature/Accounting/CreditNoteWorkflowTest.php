<?php

declare(strict_types=1);

use App\Actions\Accounting\ApplyCreditNote;
use App\Actions\Accounting\ApplyPaymentAllocations;
use App\Actions\Accounting\ApproveCreditNote;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\ReverseCreditNoteAllocation;
use App\Actions\Accounting\ReverseJournalEntry;
use App\Actions\Accounting\UpdateCreditNoteDraft;
use App\Actions\Accounting\VoidCreditNote;
use App\Actions\Accounting\VoidInvoice;
use App\Exceptions\ClosedAccountingPeriodException;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\Pas\TaxRate;
use App\Models\User;
use App\Services\Accounting\CreditNoteCalculator;
use App\Services\Accounting\CreditNoteEligibility;
use App\Services\Accounting\InvoiceBalanceService;
use App\Services\Accounting\InvoicePostingService;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;

beforeEach(function (): void {
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => '2026-11', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->actor = User::factory()->create();
    $this->customer = Contact::factory()->create();
});

/** @param list<array{0:int, 1:int}> $components */
function creditSource(array $components = [[100_000, 0]], ?Contact $customer = null, string $date = '2026-11-10'): Invoice
{
    $net = array_sum(array_column($components, 0));
    $tax = array_sum(array_column($components, 1));
    $invoice = Invoice::factory()->create(['contact_id' => ($customer ?? test()->customer)->id, 'issue_date' => $date, 'number' => 'INV-TEST-'.fake()->unique()->numerify('######'), 'vatable_sales_centavos' => $net, 'vat_centavos' => $tax, 'total_centavos' => $net + $tax]);
    foreach ($components as $index => [$lineNet, $lineTax]) {
        InvoiceLine::factory()->forInvoice($invoice)->create(['line_number' => $index + 1, 'description' => 'Original charge '.($index + 1), 'account_id' => ChartOfAccount::query()->where('code', '4100')->value('id'), 'tax_rate_id' => $lineTax !== 0 ? TaxRate::query()->where('code', 'VAT_12_SALES')->value('id') : null, 'unit_price_centavos' => $lineNet, 'line_net_centavos' => $lineNet, 'line_tax_centavos' => $lineTax]);
    }
    app(InvoicePostingService::class)->post($invoice, test()->actor->id);
    $invoice->forceFill(['status' => Invoice::STATUS_APPROVED, 'approved_at' => now()])->save();

    return $invoice->refresh();
}

function creditDraft(Invoice $source, int $amount, string $date = '2026-11-15', array $ids = []): CreditNote
{
    return app(CreateCreditNoteDraft::class)->execute($source, ['issue_date' => $date, 'amount_centavos' => $amount, 'reason' => 'Charge correction', 'source_invoice_line_ids' => $ids], test()->actor->id);
}

function creditIssue(CreditNote $note): CreditNote
{
    return app(ApproveCreditNote::class)->execute($note, test()->actor->id, $note->revision);
}

function creditCash(Invoice $invoice, int $amount, bool $post = true): Payment
{
    $payment = Payment::factory()->create(['contact_id' => $invoice->contact_id, 'payment_date' => '2026-11-11', 'amount_centavos' => $amount, 'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->value('id')]);
    app(ApplyPaymentAllocations::class)->execute($payment, [['invoice_id' => $invoice->id, 'amount_centavos' => $amount]]);

    return $post ? app(PostPayment::class)->execute($payment->refresh(), test()->actor->id) : $payment->refresh();
}

it('creates a numbered reviewable draft without changing balances or the ledger', function (): void {
    $source = creditSource([[10_000, 1_200]]);
    $note = creditDraft($source, 2_800);
    expect($note->number)->toStartWith('CN-2026-')
        ->and($note->net_centavos)->toBe(2_500)->and($note->tax_centavos)->toBe(300)
        ->and($note->status)->toBe('draft')->and($note->journal_entry_id)->toBeNull()
        ->and($note->lines()->count())->toBe(1)->and(JournalEntry::query()->count())->toBe(1)
        ->and($source->refresh()->amount_credited_centavos)->toBe(0);
});

it('updates a draft and rejects stale edits', function (): void {
    $note = creditDraft(creditSource(), 20_000);
    $data = ['issue_date' => '2026-11-16', 'amount_centavos' => 30_000, 'reason' => 'Updated correction'];
    $updated = app(UpdateCreditNoteDraft::class)->execute($note, $data, 1);
    expect($updated->revision)->toBe(2)->and($updated->total_centavos)->toBe(30_000);
    expect(fn () => app(UpdateCreditNoteDraft::class)->execute($note, $data, 1))->toThrow(DomainException::class, 'changed');
});

it('issues once with a balanced journal and an archived PDF while preserving cash', function (): void {
    $source = creditSource();
    $draft = creditDraft($source, 20_000);
    $note = creditIssue($draft);
    expect($note->status)->toBe('approved')->and($note->journalEntry->total_debit_centavos)->toBe(20_000)
        ->and($note->journalEntry->total_credit_centavos)->toBe(20_000)
        ->and($note->availableCentavos())->toBe(0)->and($source->refresh()->amount_paid_centavos)->toBe(0)
        ->and($source->amount_credited_centavos)->toBe(20_000)
        ->and(app(InvoiceBalanceService::class)->remainingCentavosFor($source))->toBe(80_000)
        ->and(DocumentArchive::query()->where('document_type', 'credit_note')->count())->toBe(1);
    expect(fn () => creditIssue($draft))->toThrow(DomainException::class);
    expect(JournalEntry::query()->where('source_type', CreditNote::class)->count())->toBe(1);
});

it('retains paid excess and applies it to another invoice without another journal', function (): void {
    $source = creditSource();
    creditCash($source, 80_000);
    $note = creditIssue(creditDraft($source, 30_000));
    expect($note->availableCentavos())->toBe(10_000)->and($source->refresh()->amount_paid_centavos)->toBe(80_000)
        ->and($source->amount_credited_centavos)->toBe(20_000)->and($source->balanceDue()->centavos())->toBe(0);
    $target = creditSource([[50_000, 0]], date: '2026-11-16');
    $journalCount = JournalEntry::query()->count();
    $applied = app(ApplyCreditNote::class)->execute($note, $target, 10_000, CarbonImmutable::parse('2026-11-17'), $this->actor->id);
    expect($applied->availableCentavos())->toBe(0)->and($target->refresh()->amount_credited_centavos)->toBe(10_000)
        ->and(JournalEntry::query()->count())->toBe($journalCount);
    expect(fn () => app(ApplyCreditNote::class)->execute($note, $target, 1, CarbonImmutable::parse('2026-11-17'), $this->actor->id))->toThrow(DomainException::class, 'changed');
});

it('creates available credit for a fully paid invoice without refunding cash', function (): void {
    $source = creditSource();
    creditCash($source, 100_000);
    $note = creditIssue(creditDraft($source, 20_000));
    expect($note->availableCentavos())->toBe(20_000)->and($note->allocations()->count())->toBe(0)
        ->and($source->refresh()->amount_paid_centavos)->toBe(100_000)->and(Payment::query()->count())->toBe(1);
});

it('credits selected original lines and refuses other invoice lines', function (): void {
    $source = creditSource([[10_000, 0], [20_000, 0]]);
    $lineId = $source->lines()->orderByDesc('line_number')->firstOrFail()->id;
    $note = creditDraft($source, 10_000, ids: [$lineId]);
    expect($note->lines()->firstOrFail()->source_invoice_line_id)->toBe($lineId);
    expect(fn () => creditDraft($source, 20_001, ids: [$lineId]))->toThrow(DomainException::class);
    $other = creditSource();
    expect(fn () => creditDraft($source, 1, ids: [$other->lines()->firstOrFail()->id]))->toThrow(DomainException::class);
});

it('rechecks cumulative caps when two drafts compete for the same charges', function (): void {
    $source = creditSource();
    $first = creditDraft($source, 60_000);
    $second = creditDraft($source, 50_000);
    creditIssue($first);
    expect(fn () => creditIssue($second))->toThrow(DomainException::class, 'remaining');
    expect($second->refresh()->status)->toBe('draft')->and($second->journal_entry_id)->toBeNull();
});

it('uses half-even component rounding and releases the exact remaining cent', function (): void {
    $source = creditSource([[3, 1]]);
    $first = creditIssue(creditDraft($source, 2));
    expect($first->net_centavos)->toBe(2)->and($first->tax_centavos)->toBe(0);
    $last = creditIssue(creditDraft($source, 2));
    expect($last->net_centavos)->toBe(1)->and($last->tax_centavos)->toBe(1)
        ->and(app(CreditNoteCalculator::class)->remainingLines($source)[0]['total_centavos'])->toBe(0);
    expect(fn () => creditDraft($source, 1))->toThrow(DomainException::class);
});

it('allocates rounding residues deterministically across equal charges', function (): void {
    $source = creditSource([[1, 0], [1, 0], [1, 0]]);
    $first = app(CreditNoteCalculator::class)->calculate($source, 1);
    $second = app(CreditNoteCalculator::class)->calculate($source, 1);
    expect(array_column($first, 'net_centavos'))->toBe([1, 0, 0])->and($second)->toBe($first);
});

it('reduces discounts proportionally and fully credits the exact remaining original amount', function (): void {
    $source = creditSource([[100_000, 12_000], [-10_000, -1_200]]);
    $first = creditIssue(creditDraft($source, 50_400));
    expect($first->lines()->pluck('net_centavos')->all())->toBe([50_000, -5_000])
        ->and($first->lines()->pluck('tax_centavos')->all())->toBe([6_000, -600]);
    $last = creditIssue(creditDraft($source, 50_400));
    expect($last->total_centavos)->toBe(50_400)->and($source->refresh()->amount_credited_centavos)->toBe(100_800);
    expect(fn () => creditDraft($source, 1))->toThrow(DomainException::class);
});

it('refuses selected charge discounts that would change their original proportional treatment', function (): void {
    $source = creditSource([[100_000, 0], [-10_000, 0]]);
    expect(fn () => creditDraft($source, 10_000, ids: [$source->lines()->firstOrFail()->id]))->toThrow(DomainException::class, 'discounts');
});

it('uses stored tax amounts and original accounts after live tax and contact settings change', function (): void {
    $source = creditSource([[10_000, 1_200]]);
    $evidence = app(CreditNoteEligibility::class)->assertSource($source);
    TaxRate::query()->where('code', 'VAT_12_SALES')->update(['rate_bps' => 500]);
    $source->contact->update(['receivable_account_id' => ChartOfAccount::factory()->asset()->create()->id]);
    $note = creditIssue(creditDraft($source, 5_600));
    expect($note->tax_centavos)->toBe(600)->and($note->receivable_account_id)->toBe($evidence['receivable_account_id']);
});

it('rejects source invoices without usable original evidence', function (string $kind): void {
    $source = creditSource();
    if ($kind === 'opening') {
        $source->forceFill(['is_opening_item' => true])->save();
    }
    if ($kind === 'missing') {
        $source->forceFill(['journal_entry_id' => null])->save();
    }
    if ($kind === 'reversed') {
        app(ReverseJournalEntry::class)->execute($source->journalEntry, $this->actor->id, CarbonImmutable::parse('2026-11-12'), 'Original correction', fromDocument: true);
    }
    if ($kind === 'inconsistent') {
        $source->lines()->firstOrFail()->update(['line_net_centavos' => 1]);
    }
    expect(fn () => creditDraft($source->refresh(), 20_000))->toThrow(DomainException::class);
})->with(['opening', 'missing', 'reversed', 'inconsistent']);

it('rejects cross-organisation access and cross-currency writes', function (): void {
    $source = creditSource();
    $note = creditDraft($source, 20_000);
    expect(fn () => $note->forceFill(['currency' => 'AED'])->save())->toThrow(DomainException::class);
    School::factory()->create()->makeCurrent();
    expect(fn () => creditDraft($source, 10_000))->toThrow(DomainException::class);
});

it('refuses allocations to another payer or a different original receivable account', function (bool $samePayer): void {
    $source = creditSource();
    creditCash($source, 100_000);
    $note = creditIssue(creditDraft($source, 20_000));
    $customer = $samePayer ? $this->customer : Contact::factory()->create();
    if ($samePayer) {
        $customer->update(['receivable_account_id' => ChartOfAccount::factory()->asset()->create()->id]);
    }
    $target = creditSource(customer: $customer, date: '2026-11-16');
    expect(fn () => app(ApplyCreditNote::class)->execute($note, $target, 10_000, CarbonImmutable::parse('2026-11-17'), $this->actor->id))->toThrow(DomainException::class);
})->with([true, false]);

it('records allocation reversals without erasing history or reposting the credit', function (): void {
    $source = creditSource();
    $note = creditIssue(creditDraft($source, 20_000));
    $allocation = $note->allocations()->firstOrFail();
    $reversed = app(ReverseCreditNoteAllocation::class)->execute($note, $allocation, CarbonImmutable::parse('2026-11-18'), 'Use against a different invoice', $this->actor->id);
    expect($reversed->availableCentavos())->toBe(20_000)->and($source->refresh()->amount_credited_centavos)->toBe(0)
        ->and($allocation->refresh()->reversal_date->toDateString())->toBe('2026-11-18')
        ->and(CreditNoteAllocation::query()->count())->toBe(1)->and(JournalEntry::query()->where('source_type', CreditNote::class)->count())->toBe(1);
    expect(fn () => $allocation->delete())->toThrow(DomainException::class);
});

it('cancels a used credit with all affected balances and an offsetting posted journal', function (): void {
    $source = creditSource();
    creditCash($source, 80_000);
    $note = creditIssue(creditDraft($source, 30_000));
    $target = creditSource(date: '2026-11-16');
    $note = app(ApplyCreditNote::class)->execute($note, $target, 10_000, CarbonImmutable::parse('2026-11-17'), $this->actor->id);
    $voided = app(VoidCreditNote::class)->execute($note, $this->actor->id, 'Cancel correction', CarbonImmutable::parse('2026-11-20'));
    expect($voided->status)->toBe('voided')->and($voided->availableCentavos())->toBe(0)
        ->and($source->refresh()->amount_credited_centavos)->toBe(0)->and($target->refresh()->amount_credited_centavos)->toBe(0)
        ->and($source->amount_paid_centavos)->toBe(80_000)->and($note->allocations()->whereNull('reversal_date')->count())->toBe(0)
        ->and($voided->journalEntry->status)->toBe('posted')->and($voided->journalEntry->reversalEntries()->count())->toBe(1);
});

it('rejects cancellation backdated before an allocation and rolls back closed-period cancellation', function (): void {
    $source = creditSource();
    $note = creditIssue(creditDraft($source, 20_000));
    expect(fn () => app(VoidCreditNote::class)->execute($note, $this->actor->id, 'Cancel', CarbonImmutable::parse('2026-11-14')))->toThrow(DomainException::class);
    AccountingPeriod::query()->update(['status' => 'closed']);
    expect(fn () => app(VoidCreditNote::class)->execute($note, $this->actor->id, 'Cancel', CarbonImmutable::parse('2026-11-20')))->toThrow(ClosedAccountingPeriodException::class);
    expect($note->refresh()->status)->toBe('approved')->and($note->allocations()->whereNull('reversal_date')->count())->toBe(1)
        ->and($source->refresh()->amount_credited_centavos)->toBe(20_000);
});

it('rejects a replacement credit backdated before the prior cancellation', function (): void {
    $source = creditSource();
    $note = creditIssue(creditDraft($source, 100_000));
    app(VoidCreditNote::class)->execute($note, $this->actor->id, 'Cancel', CarbonImmutable::parse('2026-11-20'));
    expect(fn () => creditDraft($source, 100_000, '2026-11-16'))->toThrow(DomainException::class, 'business date');
    expect(creditDraft($source, 100_000, '2026-11-20')->total_centavos)->toBe(100_000);
});

it('rolls back posting and allocations when archiving the issued PDF fails', function (): void {
    $source = creditSource();
    $note = creditDraft($source, 20_000);
    DocumentArchive::creating(fn () => throw new RuntimeException('Archive unavailable'));
    expect(fn () => creditIssue($note))->toThrow(RuntimeException::class, 'Archive unavailable');
    expect($note->refresh()->status)->toBe('draft')->and($note->journal_entry_id)->toBeNull()
        ->and($source->refresh()->amount_credited_centavos)->toBe(0)->and(CreditNoteAllocation::query()->count())->toBe(0)
        ->and(JournalEntry::query()->where('source_type', CreditNote::class)->count())->toBe(0);
});

it('keeps issued figures and lines immutable and protects direct reversals and invoice voids', function (): void {
    $source = creditSource();
    $note = creditIssue(creditDraft($source, 20_000));
    expect(fn () => $note->update(['total_centavos' => 1]))->toThrow(DomainException::class);
    expect(fn () => $note->lines()->firstOrFail()->update(['net_centavos' => 1]))->toThrow(DomainException::class);
    expect(fn () => $note->delete())->toThrow(DomainException::class);
    expect(fn () => app(ReverseJournalEntry::class)->execute($note->journalEntry, $this->actor->id))->toThrow(DomainException::class);
    expect(fn () => app(VoidInvoice::class)->execute($source->refresh(), $this->actor->id, 'Cancel'))->toThrow(DomainException::class);
});

it('revalidates payments prepared before the credit was approved', function (): void {
    $source = creditSource();
    $payment = creditCash($source, 100_000, false);
    creditIssue(creditDraft($source, 20_000));
    expect(fn () => app(PostPayment::class)->execute($payment, $this->actor->id))->toThrow(DomainException::class);
    expect($payment->refresh()->status)->toBe('draft')->and($source->refresh()->amount_paid_centavos)->toBe(0);
});

it('rejects approval into closed periods without issuing a credit', function (): void {
    $note = creditDraft(creditSource(), 20_000);
    AccountingPeriod::query()->update(['status' => 'closed']);
    expect(fn () => creditIssue($note))->toThrow(ClosedAccountingPeriodException::class);
    expect($note->refresh()->status)->toBe('draft')->and($note->journal_entry_id)->toBeNull();
});

it('rejects direct writes through a stale draft after issue', function (): void {
    $stale = creditDraft(creditSource(), 20_000);
    creditIssue($stale);
    expect(fn () => $stale->update(['reason' => 'Overwrite issued document']))->toThrow(DomainException::class);
    expect(fn () => $stale->delete())->toThrow(DomainException::class);
});

it('freezes the current currency display when the credit is issued', function (): void {
    $note = creditDraft(creditSource(), 20_000);
    School::current()->update(['currency_display' => 'symbol']);
    $issued = creditIssue($note);
    expect($issued->currency_display)->toBe('symbol');
    School::current()->update(['currency_display' => 'hidden']);
    expect($issued->refresh()->currency_display)->toBe('symbol');
});

it('proportions very large original values without overflowing intermediate products', function (): void {
    $source = creditSource([[8_000_000_000_000, 960_000_000_000]]);
    $lines = app(CreditNoteCalculator::class)->calculate($source, 4_480_000_000_000);
    expect($lines[0]['net_centavos'])->toBe(4_000_000_000_000)->and($lines[0]['tax_centavos'])->toBe(480_000_000_000);
});

it('rejects a stale approval whose original component split has changed', function (): void {
    $source = creditSource([[1, 1]]);
    $first = creditDraft($source, 1);
    $second = creditDraft($source, 1);
    creditIssue($first);
    expect(fn () => creditIssue($second))->toThrow(DomainException::class, 'remaining original charges changed');
    $updated = app(UpdateCreditNoteDraft::class)->execute($second, ['issue_date' => '2026-11-15', 'amount_centavos' => 1, 'reason' => 'Reviewed final cent'], $second->revision);
    expect(creditIssue($updated)->total_centavos)->toBe(1);
});
