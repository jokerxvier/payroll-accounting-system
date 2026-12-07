<?php

declare(strict_types=1);

use App\Actions\Accounting\ApplyPaymentAllocations;
use App\Actions\Accounting\CreatePaymentAcknowledgement;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\VoidPayment;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\AuditLog;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\InternalNumberCounter;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\InvoicePostingService;
use App\Services\Accounting\PaymentAcknowledgementPdf;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 10:15:30'));
    $this->seed(AccountingCatalogSeeder::class);
    $this->period = AccountingPeriod::factory()->create(['code' => '2026-11', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->actor = User::factory()->withoutLmsMirror()->create();
    $this->customer = Contact::factory()->create(['name' => 'Synthetic Receipt Customer', 'email' => 'payer@example.test']);
});

function acknowledgementSource(int $amount = 100_000): Invoice
{
    $invoice = Invoice::factory()->create([
        'contact_id' => test()->customer->id, 'issue_date' => '2026-11-10',
        'status' => Invoice::STATUS_APPROVED, 'student_name' => 'Sample Student',
        'vatable_sales_centavos' => $amount, 'vat_centavos' => 0, 'total_centavos' => $amount,
    ]);
    InvoiceLine::factory()->forInvoice($invoice)->create([
        'account_id' => ChartOfAccount::query()->where('code', '4100')->value('id'),
        'unit_price_centavos' => $amount, 'line_net_centavos' => $amount, 'line_tax_centavos' => 0,
    ]);
    app(InvoicePostingService::class)->post($invoice, test()->actor->id);

    return $invoice->refresh();
}

/** @param list<array{0:Invoice,1:int}> $allocations */
function acknowledgementPayment(int $gross = 100_000, array $allocations = [], int $fee = 0): Payment
{
    $payment = Payment::factory()->create([
        'contact_id' => test()->customer->id, 'payment_date' => '2026-11-15', 'amount_centavos' => $gross,
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->value('id'),
        'fee_centavos' => $fee, 'fee_account_id' => $fee > 0 ? ChartOfAccount::factory()->expense()->create()->id : null,
        'gateway_provider' => $fee > 0 ? 'test_gateway' : null, 'gateway_reference' => $fee > 0 ? 'private-gateway-reference' : null,
        'reference' => 'Customer reference',
    ]);
    if ($allocations !== []) {
        app(ApplyPaymentAllocations::class)->execute($payment, array_map(
            fn (array $pair): array => ['invoice_id' => $pair[0]->id, 'amount_centavos' => $pair[1]], $allocations,
        ));
    }

    return app(PostPayment::class)->execute($payment->refresh(), test()->actor->id);
}

function issueAcknowledgement(Payment $payment): PaymentAcknowledgement
{
    return app(CreatePaymentAcknowledgement::class)->execute($payment, test()->actor->id);
}

/** @return array<string, mixed> */
function acknowledgementFinancialFingerprint(): array
{
    $result = [];
    foreach (['pas_payments', 'pas_payment_allocations', 'pas_invoices', 'pas_invoice_lines', 'pas_journal_entries', 'pas_journal_entry_lines'] as $table) {
        $result[$table] = DB::table($table)->orderBy('id')->get()->toJson();
    }

    return $result;
}

it('freezes a partial receipt without changing payment, invoice, allocations or ledger history', function (): void {
    $invoice = acknowledgementSource();
    $payment = acknowledgementPayment(40_000, [[$invoice, 40_000]]);
    $before = acknowledgementFinancialFingerprint();
    $ack = issueAcknowledgement($payment);

    expect($ack->number)->toBe('PA-2026-00001')
        ->and($ack->issue_date->toDateString())->toBe('2026-11-29')
        ->and($ack->issued_at->format('H:i:s'))->toBe('10:15:30')
        ->and($ack->amount_centavos)->toBe(40_000)
        ->and($ack->allocated_centavos)->toBe(40_000)
        ->and($ack->unallocated_centavos)->toBe(0)
        ->and($ack->snapshot['payment_date'])->toBe('2026-11-15')
        ->and($ack->snapshot['allocations'][0]['invoice_number'])->toBe($invoice->number)
        ->and($ack->snapshot['allocations'][0]['student_name'])->toBe('Sample Student')
        ->and(acknowledgementFinancialFingerprint())->toBe($before)
        ->and(DocumentArchive::query()->where('document_type', 'payment_ack')->count())->toBe(1)
        ->and(app(PaymentAcknowledgementPdf::class)->bytes($ack))->toStartWith('%PDF-');
});

it('records several invoices and the remaining customer advance in gross amounts', function (): void {
    $first = acknowledgementSource(60_000);
    $second = acknowledgementSource(30_000);
    $ack = issueAcknowledgement(acknowledgementPayment(120_000, [[$first, 60_000], [$second, 30_000]], 2_500));

    expect($ack->amount_centavos)->toBe(120_000)->and($ack->allocated_centavos)->toBe(90_000)
        ->and($ack->unallocated_centavos)->toBe(30_000)->and($ack->snapshot['allocations'])->toHaveCount(2)
        ->and($ack->snapshot['evidence']['fee_centavos'])->toBe(2_500)
        ->and($ack->snapshot['gateway_reference'])->toBe('private-gateway-reference');
});

it('acknowledges a completely unallocated customer advance', function (): void {
    $ack = issueAcknowledgement(acknowledgementPayment(85_050));
    expect($ack->allocated_centavos)->toBe(0)->and($ack->unallocated_centavos)->toBe(85_050)
        ->and($ack->snapshot['allocations'])->toBe([]);
});

it('returns the original acknowledgement after repeats, related changes and payment voiding', function (): void {
    $payment = acknowledgementPayment();
    $ack = issueAcknowledgement($payment);
    $original = $ack->fresh()->getRawOriginal();
    $this->customer->update(['name' => 'Renamed after issue']);
    $school = School::current();
    $school->update(['registered_name' => 'Renamed school', 'currency_display' => 'hidden']);
    $repeated = issueAcknowledgement($payment);
    app(VoidPayment::class)->execute($payment, $this->actor->id, 'Duplicate receipt');
    $voided = issueAcknowledgement($payment);

    expect($repeated->getRawOriginal())->toBe($original)->and($voided->id)->toBe($ack->id)
        ->and($voided->snapshot['payer_name'])->toBe('Synthetic Receipt Customer')
        ->and($voided->currency_display)->toBe('code')
        ->and(PaymentAcknowledgement::query()->count())->toBe(1)
        ->and(InternalNumberCounter::query()->value('next_number'))->toBe(2);
});

it('issues an acknowledgement for a historical payment in closed books without reopening them', function (): void {
    $payment = acknowledgementPayment();
    $this->period->update(['status' => AccountingPeriod::STATUS_CLOSED]);
    $before = acknowledgementFinancialFingerprint();
    expect(issueAcknowledgement($payment)->payment_id)->toBe($payment->id)
        ->and($this->period->fresh()->status)->toBe(AccountingPeriod::STATUS_CLOSED)
        ->and(acknowledgementFinancialFingerprint())->toBe($before);
});

it('supports valid payments against imported invoices with no original invoice posting', function (): void {
    $invoice = Invoice::factory()->create([
        'contact_id' => $this->customer->id, 'issue_date' => '2026-11-01',
        'status' => Invoice::STATUS_APPROVED, 'is_opening_item' => true, 'total_centavos' => 100_000,
    ]);
    $ack = issueAcknowledgement(acknowledgementPayment(100_000, [[$invoice, 100_000]]));
    expect($ack->allocated_centavos)->toBe(100_000)->and($invoice->journal_entry_id)->toBeNull();
});

it('rolls back only acknowledgement, archive and numbering when archival fails', function (): void {
    $payment = acknowledgementPayment();
    $before = acknowledgementFinancialFingerprint();
    DocumentArchive::creating(fn () => throw new RuntimeException('Synthetic PDF persistence failure'));
    try {
        expect(fn () => issueAcknowledgement($payment))->toThrow(RuntimeException::class, 'Synthetic PDF');
        expect(PaymentAcknowledgement::query()->count())->toBe(0)
            ->and(DocumentArchive::query()->count())->toBe(0)
            ->and(InternalNumberCounter::query()->count())->toBe(0)
            ->and(acknowledgementFinancialFingerprint())->toBe($before);
    } finally {
        DocumentArchive::flushEventListeners();
        DocumentArchive::clearBootedModels();
    }
    expect(issueAcknowledgement($payment)->number)->toBe('PA-2026-00001');
});

it('encrypts private snapshot data and excludes it from audit and ordinary serialization', function (): void {
    $ack = issueAcknowledgement(acknowledgementPayment());
    $audit = AuditLog::query()->where('auditable_type', PaymentAcknowledgement::class)->where('auditable_id', $ack->id)->firstOrFail();
    expect($ack->getRawOriginal('snapshot'))->not->toContain('Synthetic Receipt Customer')
        ->and($ack->fresh()->snapshot['payer_name'])->toBe('Synthetic Receipt Customer')
        ->and($ack->toArray())->not->toHaveKey('snapshot')
        ->and($audit->after)->not->toHaveKey('snapshot');
});

it('rejects edits and deletion through loaded or stale acknowledgement models', function (): void {
    $ack = issueAcknowledgement(acknowledgementPayment());
    $stale = $ack->fresh();
    expect(fn () => $ack->update(['number' => 'CHANGED']))->toThrow(DomainException::class)
        ->and(fn () => $stale->update(['snapshot' => ['version' => 99]]))->toThrow(DomainException::class)
        ->and(fn () => $stale->delete())->toThrow(DomainException::class);
    expect($ack->fresh()->number)->toBe('PA-2026-00001');
});

it('rejects unposted, voided, disbursement or unsupported legacy payments', function (string $case): void {
    $payment = $case === 'legacy' ? Payment::factory()->posted()->create(['contact_id' => $this->customer->id]) : acknowledgementPayment();
    if ($case === 'voided') {
        app(VoidPayment::class)->execute($payment, $this->actor->id, 'Correction');
    } elseif ($case === 'draft') {
        DB::table('pas_payments')->where('id', $payment->id)->update(['status' => Payment::STATUS_DRAFT]);
    } elseif ($case === 'disbursement') {
        DB::table('pas_payments')->where('id', $payment->id)->update(['type' => Payment::TYPE_DISBURSEMENT]);
    }
    expect(fn () => issueAcknowledgement($payment))->toThrow(DomainException::class);
    expect(PaymentAcknowledgement::query()->count())->toBe(0);
})->with(['draft', 'voided', 'disbursement', 'legacy']);

it('rejects reversed and mismatched original journal evidence', function (string $case): void {
    $payment = acknowledgementPayment();
    $changes = match ($case) {
        'reversed' => ['reversed_at' => now()],
        'wrong_source' => ['source_id' => $payment->id + 999],
        'wrong_currency' => ['currency' => 'AED'],
        'wrong_date' => ['date' => '2026-11-16'],
    };
    DB::table('pas_journal_entries')->where('id', $payment->journal_entry_id)->update($changes);
    expect(fn () => issueAcknowledgement($payment))->toThrow(DomainException::class);
})->with(['reversed', 'wrong_source', 'wrong_currency', 'wrong_date']);

it('rejects gross, fee and allocation totals that disagree with posted evidence', function (string $case): void {
    $invoice = acknowledgementSource();
    $payment = acknowledgementPayment(100_000, [[$invoice, 80_000]], 2_500);
    if ($case === 'allocation') {
        DB::table('pas_payment_allocations')->where('payment_id', $payment->id)->update(['amount_centavos' => 70_000]);
    } elseif ($case === 'gross') {
        DB::table('pas_payments')->where('id', $payment->id)->update(['amount_centavos' => 110_000]);
    } elseif ($case === 'fee') {
        DB::table('pas_payments')->where('id', $payment->id)->update(['fee_centavos' => 3_000]);
    } else {
        DB::table('pas_journal_entry_lines')->where('journal_entry_id', $payment->journal_entry_id)->where('line_number', 3)->update(['credit_centavos' => 79_999]);
    }
    expect(fn () => issueAcknowledgement($payment))->toThrow(DomainException::class);
})->with(['gross', 'fee', 'allocation', 'credit']);

it('rejects allocation customer, currency and tenant mismatches', function (string $case): void {
    $invoice = acknowledgementSource();
    $payment = acknowledgementPayment(100_000, [[$invoice, 100_000]]);
    $changes = match ($case) {
        'customer' => ['contact_id' => Contact::factory()->create()->id],
        'currency' => ['currency' => 'AED'],
        'tenant' => ['school_id' => School::factory()->create()->id],
    };
    DB::table('pas_invoices')->where('id', $invoice->id)->update($changes);
    expect(fn () => issueAcknowledgement($payment))->toThrow(DomainException::class);
})->with(['customer', 'currency', 'tenant']);

it('requires current organisation context even for an already issued acknowledgement', function (): void {
    $payment = acknowledgementPayment();
    issueAcknowledgement($payment);
    $other = School::factory()->create();
    $other->makeCurrent();
    expect(fn () => issueAcknowledgement($payment))->toThrow(DomainException::class, 'current organisation');
    School::forgetCurrent();
    expect(fn () => issueAcknowledgement($payment))->toThrow(DomainException::class, 'current organisation');
});

it('preserves the organisation currency and selected display for non PHP receipts', function (string $currency): void {
    $school = School::factory()->create(['base_currency' => $currency, 'currency_display' => 'hidden']);
    $school->makeCurrent();
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => '2026-11', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->customer = Contact::factory()->create();
    $ack = issueAcknowledgement(acknowledgementPayment(12_345));
    expect($ack->currency)->toBe($currency)->and($ack->currency_display)->toBe('hidden')
        ->and($ack->amount_centavos)->toBe(12_345)->and($ack->snapshot['currency'])->toBe($currency);
})->with(['AED', 'USD']);
