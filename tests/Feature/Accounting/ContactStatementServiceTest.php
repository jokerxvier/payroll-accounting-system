<?php

declare(strict_types=1);

use App\Actions\Accounting\ApplyCreditNote;
use App\Actions\Accounting\ApplyPaymentAllocations;
use App\Actions\Accounting\ApproveCreditNote;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Actions\Accounting\PostOpeningBalances;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\RecordOpeningItems;
use App\Actions\Accounting\ReverseCreditNoteAllocation;
use App\Actions\Accounting\ReverseJournalEntry;
use App\Actions\Accounting\VoidCreditNote;
use App\Actions\Accounting\VoidInvoice;
use App\Actions\Accounting\VoidPayment;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\InvoicePostingService;
use App\Services\Accounting\Reports\ContactStatementService;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
    $this->actor = User::factory()->withoutLmsMirror()->create();
    $this->contact = Contact::factory()->create(['is_customer' => true, 'is_supplier' => true]);
});

function statementInvoice(int $amount = 100_000, string $date = '2026-11-01', string $type = 'sales'): Invoice
{
    $invoice = Invoice::factory()->create(['contact_id' => test()->contact->id, 'type' => $type, 'issue_date' => $date, 'status' => Invoice::STATUS_APPROVED, 'total_centavos' => $amount, 'vatable_sales_centavos' => $amount, 'vat_centavos' => 0]);
    InvoiceLine::factory()->forInvoice($invoice)->create(['account_id' => ChartOfAccount::query()->where('code', $type === 'sales' ? '4100' : '5300')->value('id'), 'unit_price_centavos' => $amount, 'line_net_centavos' => $amount, 'line_tax_centavos' => 0]);
    app(InvoicePostingService::class)->post($invoice, test()->actor->id);

    return $invoice->refresh();
}

function statementPayment(int $gross, string $date, ?Invoice $invoice = null, ?int $allocated = null, string $type = 'receipt', int $fee = 0): Payment
{
    $payment = Payment::factory()->create(['contact_id' => test()->contact->id, 'type' => $type, 'payment_date' => $date, 'amount_centavos' => $gross, 'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->value('id'), 'fee_centavos' => $fee, 'fee_account_id' => $fee > 0 ? ChartOfAccount::factory()->expense()->create()->id : null]);
    if ($invoice !== null) {
        app(ApplyPaymentAllocations::class)->execute($payment, [['invoice_id' => $invoice->id, 'amount_centavos' => $allocated ?? $gross]]);
    }

    return app(PostPayment::class)->execute($payment->refresh(), test()->actor->id);
}

function statementBuild(string $from = '2026-11-01', string $to = '2026-11-30', string $type = 'customer'): array
{
    return app(ContactStatementService::class)->build(test()->contact, $type, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
}

function statementOpening(): Invoice
{
    app(PostOpeningBalances::class)->execute(CarbonImmutable::parse('2026-11-01'), [
        ['account_id' => ChartOfAccount::query()->where('system_code', ChartOfAccount::SYSTEM_AR_CONTROL)->value('id'), 'debit_centavos' => 100_000, 'credit_centavos' => 0],
    ], test()->actor->id, true);

    return app(RecordOpeningItems::class)->execute([['type' => 'sales', 'contact_id' => test()->contact->id, 'number' => 'OLD-1', 'issue_date' => '2026-03-01', 'due_date' => null, 'total_centavos' => 140_000, 'amount_paid_centavos' => 40_000, 'student_name' => null]], test()->actor->id)->first();
}

it('reconstructs a past invoice before its later payment and ignores current cached totals', function (): void {
    $invoice = statementInvoice();
    statementPayment(40_000, '2026-12-05', $invoice);
    DB::table('pas_invoices')->where('id', $invoice->id)->update(['amount_paid_centavos' => 999_999, 'amount_credited_centavos' => 888_888, 'status' => 'paid']);
    $november = statementBuild();
    $december = statementBuild('2026-12-01', '2026-12-31');
    expect($november['closing']['unpaid_centavos'])->toBe(100_000)->and($november['blocking_errors'])->toBe([])
        ->and($december['opening']['net_centavos'])->toBe(100_000)->and($december['closing']['net_centavos'])->toBe(60_000)
        ->and($december['invoices'][0]['paid_centavos'])->toBe(40_000);
});

it('includes later entered backdated postings and changes the source fingerprint', function (): void {
    statementInvoice();
    $before = statementBuild();
    statementPayment(20_000, '2026-11-20');
    $after = statementBuild();
    expect($after['closing']['unpaid_centavos'])->toBe(100_000)->and($after['closing']['advance_centavos'])->toBe(20_000)
        ->and($after['closing']['net_centavos'])->toBe(80_000)->and($after['source_fingerprint'])->not->toBe($before['source_fingerprint'])
        ->and(statementBuild()['source_fingerprint'])->toBe($after['source_fingerprint']);
});

it('uses payment reversal business dates rather than current void status or execution timestamps', function (): void {
    $invoice = statementInvoice();
    $payment = statementPayment(40_000, '2026-11-10', $invoice);
    app(VoidPayment::class)->execute($payment, $this->actor->id, 'Correction', CarbonImmutable::parse('2026-12-05'));
    expect(statementBuild()['closing']['net_centavos'])->toBe(60_000)
        ->and(statementBuild('2026-12-01', '2026-12-31')['closing']['net_centavos'])->toBe(100_000);
});

it('retains invoice original and reversal movements when it is voided today', function (): void {
    $invoice = statementInvoice();
    app(VoidInvoice::class)->execute($invoice, $this->actor->id, 'Correction', CarbonImmutable::parse('2026-12-05'));
    $november = statementBuild();
    $december = statementBuild('2026-12-01', '2026-12-31');
    expect($november['closing']['net_centavos'])->toBe(100_000)->and($november['blocking_errors'])->toBe([])
        ->and($december['closing']['net_centavos'])->toBe(0)->and($december['activity'][0]['type'])->toBe('invoice_void');
});

it('keeps supplier and customer sides separate and uses gross cash excluding fees', function (): void {
    $sales = statementInvoice();
    $purchase = statementInvoice(200_000, '2026-11-01', 'purchase');
    statementPayment(120_000, '2026-11-10', $sales, 100_000, 'receipt', 2_500);
    statementPayment(60_000, '2026-11-10', $purchase, 50_000, 'disbursement', 3_000);
    $customer = statementBuild();
    $supplier = statementBuild(type: 'supplier');
    expect($customer['closing'])->toBe(['unpaid_centavos' => 0, 'unapplied_credit_centavos' => 0, 'advance_centavos' => 20_000, 'net_centavos' => -20_000])
        ->and($supplier['closing'])->toBe(['unpaid_centavos' => 150_000, 'unapplied_credit_centavos' => 0, 'advance_centavos' => 10_000, 'net_centavos' => 140_000])
        ->and($supplier['blocking_errors'])->toBe([]);
});

it('counts credit approval once and treats allocations and reversals as neutral net movements', function (): void {
    $original = statementInvoice();
    statementPayment(100_000, '2026-11-02', $original);
    $draft = app(CreateCreditNoteDraft::class)->execute($original, ['issue_date' => '2026-11-03', 'amount_centavos' => 20_000, 'reason' => 'Correction'], $this->actor->id);
    $credit = app(ApproveCreditNote::class)->execute($draft, $this->actor->id, $draft->revision);
    $target = statementInvoice(60_000, '2026-11-04');
    $credit = app(ApplyCreditNote::class)->execute($credit, $target, 20_000, CarbonImmutable::parse('2026-11-05'), $this->actor->id);
    $allocation = $credit->allocations()->firstOrFail();
    $credit = app(ReverseCreditNoteAllocation::class)->execute($credit, $allocation, CarbonImmutable::parse('2026-11-06'), 'Undo application', $this->actor->id);
    app(VoidCreditNote::class)->execute($credit, $this->actor->id, 'Cancel credit', CarbonImmutable::parse('2026-11-07'));
    $before = statementBuild('2026-11-01', '2026-11-03');
    $applied = statementBuild('2026-11-01', '2026-11-05');
    $reversed = statementBuild('2026-11-01', '2026-11-06');
    $voided = statementBuild();
    expect($before['closing']['unapplied_credit_centavos'])->toBe(20_000)
        ->and($applied['closing']['unpaid_centavos'])->toBe(40_000)->and($applied['closing']['net_centavos'])->toBe(40_000)
        ->and($reversed['closing']['unpaid_centavos'])->toBe(60_000)->and($reversed['closing']['unapplied_credit_centavos'])->toBe(20_000)->and($reversed['closing']['net_centavos'])->toBe(40_000)
        ->and($voided['closing']['net_centavos'])->toBe(60_000)->and($voided['blocking_errors'])->toBe([]);
    expect(collect($applied['activity'])->firstWhere('type', 'credit_allocation')['decrease_centavos'])->toBe(0);
});

it('pins new opening items to the original snapshot and recognises only their brought forward balances', function (): void {
    $invoice = statementOpening();
    $result = statementBuild();
    expect($invoice->opening_effective_date->toDateString())->toBe('2026-11-01')->and($invoice->opening_journal_entry_id)->not->toBeNull()
        ->and($result['closing']['net_centavos'])->toBe(100_000)->and($result['activity'][0]['date'])->toBe('2026-11-01')
        ->and($result['blocking_errors'])->toBe([])
        ->and(statementBuild('2026-10-01')['blocking_errors'])->not->toBe([]);
});

it('verifies legacy opening stamps without writing a guessed backfill', function (): void {
    $invoice = statementOpening();
    DB::table('pas_invoices')->where('id', $invoice->id)->update(['opening_effective_date' => null, 'opening_journal_entry_id' => null]);
    $result = statementBuild();
    expect($result['blocking_errors'])->toBe([])->and($invoice->fresh()->opening_effective_date)->toBeNull();
    DB::table('pas_invoices')->where('id', $invoice->id)->update(['approved_at' => null, 'sent_at' => null]);
    expect(statementBuild()['blocking_errors'])->not->toBe([]);
});

it('blocks affected imported statements when their opening snapshot was reversed without moving their effective date', function (): void {
    $invoice = statementOpening();
    $entry = JournalEntry::findOrFail($invoice->opening_journal_entry_id);
    app(ReverseJournalEntry::class)->execute($entry, $this->actor->id, CarbonImmutable::parse('2026-12-01'), 'Replace opening');
    expect(statementBuild()['blocking_errors'])->toBe([])
        ->and(statementBuild('2026-12-01', '2026-12-31')['blocking_errors'])->not->toBe([])
        ->and($invoice->fresh()->opening_effective_date->toDateString())->toBe('2026-11-01');
});

it('retains future opening cancellation dates and blocks missing legacy cancellation evidence', function (): void {
    $invoice = statementOpening();
    app(VoidInvoice::class)->execute($invoice, $this->actor->id, 'Correction', CarbonImmutable::parse('2026-12-01'));
    expect($invoice->fresh()->void_date->toDateString())->toBe('2026-12-01')
        ->and(statementBuild()['closing']['net_centavos'])->toBe(100_000)
        ->and(statementBuild()['blocking_errors'])->toBe([])
        ->and(statementBuild('2026-12-01', '2026-12-31')['closing']['net_centavos'])->toBe(0)
        ->and(statementBuild('2026-12-01', '2026-12-31')['blocking_errors'])->not->toBe([]);
    DB::table('pas_invoices')->where('id', $invoice->id)->update(['void_date' => null]);
    expect(statementBuild()['blocking_errors'])->not->toBe([]);
});

it('reports a mismatched opening account without blocking unrelated contacts', function (): void {
    $invoice = statementOpening();
    DB::table('pas_invoices')->where('id', $invoice->id)->update(['total_centavos' => 90_000]);
    expect(statementBuild()['blocking_errors'])->not->toBe([]);
    $this->contact = Contact::factory()->create();
    statementInvoice(45_000);
    expect(statementBuild()['blocking_errors'])->toBe([])->and(statementBuild()['warnings'])->not->toBe([]);
});

it('blocks source date anomalies and missing original payment evidence only on affected cutoffs', function (): void {
    $invoice = statementInvoice();
    statementPayment(20_000, '2026-10-20', $invoice);
    expect(statementBuild()['blocking_errors'])->not->toBe([]);
    $this->contact = Contact::factory()->create();
    Payment::factory()->posted()->create(['contact_id' => $this->contact->id, 'payment_date' => '2026-12-01']);
    expect(statementBuild()['blocking_errors'])->toBe([])
        ->and(statementBuild('2026-12-01', '2026-12-31')['blocking_errors'])->not->toBe([]);
});

it('rejects foreign tenant, missing tenant, wrong side and invalid ranges', function (): void {
    $other = School::factory()->create();
    $original = School::current();
    $other->makeCurrent();
    expect(fn () => statementBuild())->toThrow(DomainException::class);
    School::forgetCurrent();
    expect(fn () => statementBuild())->toThrow(DomainException::class);
    $original->makeCurrent();
    $this->contact->update(['is_supplier' => false]);
    expect(fn () => statementBuild(type: 'supplier'))->toThrow(DomainException::class)
        ->and(fn () => statementBuild('2026-12-01', '2026-11-01'))->toThrow(DomainException::class);
});

it('leaves all financial records and audit rows unchanged when building statements', function (): void {
    $invoice = statementInvoice();
    statementPayment(20_000, '2026-11-20', $invoice);
    $tables = ['pas_invoices', 'pas_payments', 'pas_payment_allocations', 'pas_journal_entries', 'pas_journal_entry_lines', 'pas_audit_logs'];
    $before = [];
    foreach ($tables as $table) {
        $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
    }
    statementBuild();
    foreach ($tables as $table) {
        expect(DB::table($table)->orderBy('id')->get()->toJson())->toBe($before[$table]);
    }
});

it('keeps inactive contacts available for historical statements', function (): void {
    statementInvoice();
    $this->contact->update(['is_active' => false]);
    expect(statementBuild()['blocking_errors'])->toBe([])->and(statementBuild()['closing']['net_centavos'])->toBe(100_000);
});

it('does not combine currencies or return other organisation activity', function (): void {
    statementInvoice(100_000);
    $other = School::factory()->create(['base_currency' => 'AED', 'currency_display' => 'symbol']);
    $other->makeCurrent();
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
    $this->contact = Contact::factory()->create();
    statementInvoice(45_050);
    $result = statementBuild();
    expect($result['currency'])->toBe('AED')->and($result['currency_display'])->toBe('symbol')
        ->and($result['closing']['net_centavos'])->toBe(45_050)->and($result['invoices'])->toHaveCount(1);
});

it('flags inconsistent original and reversal evidence rather than exporting a plausible total', function (string $case): void {
    $invoice = statementInvoice();
    if ($case === 'missing') {
        DB::table('pas_invoices')->where('id', $invoice->id)->update(['journal_entry_id' => null]);
    } elseif ($case === 'currency') {
        DB::table('pas_journal_entries')->where('id', $invoice->journal_entry_id)->update(['currency' => 'USD']);
    } else {
        app(VoidInvoice::class)->execute($invoice, $this->actor->id, 'Correction', CarbonImmutable::parse('2026-11-20'));
        DB::table('pas_journal_entries')->where('reversal_of_entry_id', $invoice->journal_entry_id)->update(['source_id' => $invoice->id + 99]);
    }
    expect(statementBuild()['blocking_errors'])->not->toBe([]);
})->with(['missing', 'currency', 'reversal_identity']);

it('detects allocations rewritten with a matching header when the original control and advance posting disagree', function (): void {
    $invoice = statementInvoice();
    $payment = statementPayment(200_000, '2026-11-20', $invoice, 100_000);
    DB::table('pas_payment_allocations')->where('payment_id', $payment->id)->update(['amount_centavos' => 20_000]);
    DB::table('pas_payments')->where('id', $payment->id)->update(['allocated_centavos' => 20_000]);
    $result = statementBuild();
    expect(implode(' ', $result['blocking_errors']))->toContain('original control postings')->toContain('unapplied advance');
});

it('uses original account evidence after contact control settings change', function (): void {
    $invoice = statementInvoice();
    statementPayment(120_000, '2026-11-20', $invoice, 100_000);
    $this->contact->update(['receivable_account_id' => ChartOfAccount::factory()->asset()->create()->id]);
    expect(statementBuild()['blocking_errors'])->toBe([]);
});

it('preserves original opening and cancellation dates against later and stale model edits', function (): void {
    $invoice = statementOpening();
    expect(fn () => $invoice->update(['opening_effective_date' => '2026-11-02']))->toThrow(DomainException::class);
    $invoice = $invoice->fresh();
    $stale = $invoice->fresh();
    app(VoidInvoice::class)->execute($invoice, $this->actor->id, 'Correction', CarbonImmutable::parse('2026-11-20'));
    expect(fn () => $stale->forceFill(['status' => Invoice::STATUS_VOIDED, 'void_date' => '2026-11-21'])->save())->toThrow(DomainException::class)
        ->and($invoice->fresh()->void_date->toDateString())->toBe('2026-11-20');
});
