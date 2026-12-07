<?php

declare(strict_types=1);

use App\Actions\Accounting\ApplyPaymentAllocations;
use App\Actions\Accounting\ApproveCreditNote;
use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\ReverseCreditNoteAllocation;
use App\Actions\Accounting\VoidCreditNote;
use App\Actions\Accounting\VoidInvoice;
use App\Actions\Accounting\VoidPayment;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'SAFETY-2026-11', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->actor->syncRoles(['accountant']);
    $this->actingAs($this->actor);
    $this->customer = Contact::factory()->create();
});

function integrationSafetyInvoice(bool $approve = true, string $date = '2026-11-10'): Invoice
{
    $invoice = Invoice::factory()->create([
        'contact_id' => test()->customer->id,
        'number' => 'INV-SAFETY-'.fake()->unique()->numerify('######'),
        'issue_date' => $date,
        'is_vat_inclusive' => false,
        'reference' => 'Original reference',
    ]);
    InvoiceLine::factory()->forInvoice($invoice)->create([
        'description' => 'Original charge', 'quantity' => '1.0000', 'unit_price_centavos' => 100_000,
        'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id, 'tax_rate_id' => null,
    ]);

    return $approve ? app(ApproveInvoice::class)->execute($invoice, test()->actor->id) : $invoice;
}

function integrationSafetyCredit(Invoice $invoice, int $amount = 20_000): CreditNote
{
    $draft = app(CreateCreditNoteDraft::class)->execute($invoice, [
        'issue_date' => '2026-11-15', 'amount_centavos' => $amount, 'reason' => 'Partial service credit',
        'source_invoice_line_ids' => [],
    ], test()->actor->id);

    return app(ApproveCreditNote::class)->execute($draft, test()->actor->id, $draft->revision);
}

function integrationSafetyPayment(Invoice $invoice, int $amount, string $date = '2026-11-11', bool $post = true): Payment
{
    $payment = Payment::factory()->create([
        'contact_id' => $invoice->contact_id, 'amount_centavos' => $amount, 'payment_date' => $date,
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id,
    ]);
    $payment = app(ApplyPaymentAllocations::class)->execute($payment, [['invoice_id' => $invoice->id, 'amount_centavos' => $amount]]);

    return $post ? app(PostPayment::class)->execute($payment, test()->actor->id) : $payment;
}

it('refuses source cancellation before its historical credit cancellation', function (?string $date): void {
    $invoice = integrationSafetyInvoice();
    $note = integrationSafetyCredit($invoice);
    app(VoidCreditNote::class)->execute($note, $this->actor->id, 'Credit cancelled', CarbonImmutable::parse('2026-11-20'));
    $journalCount = JournalEntry::query()->count();

    expect(fn () => app(VoidInvoice::class)->execute(
        $invoice->refresh(), $this->actor->id, 'Cancel source', $date === null ? null : CarbonImmutable::parse($date),
    ))->toThrow(DomainException::class, 'business date');
    expect($invoice->refresh()->status)->toBe('approved')
        ->and($invoice->journalEntry->reversed_at)->toBeNull()
        ->and(JournalEntry::query()->count())->toBe($journalCount);

    app(VoidInvoice::class)->execute($invoice->refresh(), $this->actor->id, 'Cancel after credit history', CarbonImmutable::parse('2026-11-20'));
    expect($invoice->refresh()->status)->toBe('voided')->and($note->refresh()->status)->toBe('voided');
})->with([null, '2026-11-19']);

it('refuses payment cancellation before related credit history', function (?string $date): void {
    $invoice = integrationSafetyInvoice();
    $payment = integrationSafetyPayment($invoice, 50_000);
    $note = integrationSafetyCredit($invoice->refresh());
    app(VoidCreditNote::class)->execute($note, $this->actor->id, 'Credit cancelled', CarbonImmutable::parse('2026-11-20'));
    $journalCount = JournalEntry::query()->count();

    expect(fn () => app(VoidPayment::class)->execute(
        $payment, $this->actor->id, 'Cancel payment', $date === null ? null : CarbonImmutable::parse($date),
    ))->toThrow(DomainException::class, 'business date');
    expect($payment->refresh()->status)->toBe('posted')
        ->and($payment->journalEntry->reversed_at)->toBeNull()
        ->and($invoice->refresh()->amount_paid_centavos)->toBe(50_000)
        ->and(JournalEntry::query()->count())->toBe($journalCount);

    app(VoidPayment::class)->execute($payment, $this->actor->id, 'Cancel after credit history', CarbonImmutable::parse('2026-11-20'));
    expect($payment->refresh()->status)->toBe('voided')->and($invoice->refresh()->amount_paid_centavos)->toBe(0);
})->with([null, '2026-11-19']);

it('refuses cash backdated before a reversed credit allocation even when current balance is sufficient', function (): void {
    $invoice = integrationSafetyInvoice();
    $note = integrationSafetyCredit($invoice);
    app(ReverseCreditNoteAllocation::class)->execute(
        $note, $note->allocations()->firstOrFail(), CarbonImmutable::parse('2026-11-20'), 'Release this application', $this->actor->id,
    );
    $payment = integrationSafetyPayment($invoice->refresh(), 50_000, '2026-11-19', false);
    $journalCount = JournalEntry::query()->count();

    expect(fn () => app(PostPayment::class)->execute($payment, $this->actor->id))->toThrow(DomainException::class, 'business date');
    expect($payment->refresh()->status)->toBe('draft')->and($payment->journal_entry_id)->toBeNull()
        ->and($invoice->refresh()->amount_paid_centavos)->toBe(0)
        ->and($invoice->amount_credited_centavos)->toBe(0)
        ->and($note->refresh()->availableCentavos())->toBe(20_000)
        ->and(JournalEntry::query()->count())->toBe($journalCount);

    $payment->update(['payment_date' => '2026-11-20']);
    app(PostPayment::class)->execute($payment, $this->actor->id);
    expect($invoice->refresh()->amount_paid_centavos)->toBe(50_000);
});

it('rechecks invoice mutability after route binding before a stale draft mutation', function (string $operation): void {
    $invoice = integrationSafetyInvoice(false);
    $line = $invoice->lines()->firstOrFail();
    $transitioned = false;
    $boundStatus = null;
    Invoice::retrieved(function (Invoice $bound) use ($invoice, &$transitioned, &$boundStatus): void {
        if (! $transitioned && $bound->id === $invoice->id) {
            $transitioned = true;
            $boundStatus = $bound->status;
            // The bound instance remains a draft while the database advances,
            // reproducing another request committing between binding and write.
            DB::table('pas_invoices')->where('id', $bound->id)->update(['status' => Invoice::STATUS_APPROVED, 'approved_at' => now()]);
        }
    });

    $response = $operation === 'delete'
        ? $this->delete(route('admin.invoices.destroy', $invoice))
        : $this->put(route('admin.invoices.update', $invoice), [
            'type' => 'sales', 'contact_id' => $invoice->contact_id,
            'issue_date' => '2026-11-10', 'due_date' => '2026-11-30', 'is_vat_inclusive' => false,
            'reference' => 'Stale replacement',
            'lines' => [['description' => 'Stale replacement charge', 'quantity' => '1.0000', 'unit_price_centavos' => 200_000, 'account_id' => $line->account_id, 'tax_rate_id' => null]],
        ]);
    $response->assertForbidden();
    expect($transitioned)->toBeTrue()->and($boundStatus)->toBe('draft')
        ->and($invoice->refresh()->status)->toBe('approved')
        ->and($invoice->reference)->toBe('Original reference')
        ->and($invoice->lines()->count())->toBe(1)
        ->and($line->refresh()->description)->toBe('Original charge')
        ->and($line->unit_price_centavos)->toBe(100_000);
})->with(['update', 'delete']);

it('rechecks payment mutability after route binding before deleting its allocations', function (): void {
    $invoice = integrationSafetyInvoice();
    $payment = integrationSafetyPayment($invoice, 50_000, post: false);
    $allocationId = $payment->allocations()->firstOrFail()->id;
    $transitioned = false;
    $boundStatus = null;
    Payment::retrieved(function (Payment $bound) use ($payment, &$transitioned, &$boundStatus): void {
        if (! $transitioned && $bound->id === $payment->id) {
            $transitioned = true;
            $boundStatus = $bound->status;
            DB::table('pas_payments')->where('id', $bound->id)->update(['status' => Payment::STATUS_POSTED, 'posted_at' => now()]);
        }
    });

    $this->delete(route('admin.payments.destroy', $payment))->assertForbidden();
    expect($transitioned)->toBeTrue()->and($boundStatus)->toBe('draft')->and($payment->refresh()->status)->toBe('posted')
        ->and($payment->allocations()->sole()->id)->toBe($allocationId)
        ->and($payment->amount_centavos)->toBe(50_000)
        ->and($invoice->refresh()->amount_paid_centavos)->toBe(0);
});

it('posts cash to each original receivable account after the contact override changes', function (): void {
    $first = integrationSafetyInvoice();
    $firstControl = $first->journalEntry->lines()->where('line_number', 1)->firstOrFail()->account_id;
    integrationSafetyCredit($first);
    $secondControl = ChartOfAccount::factory()->asset()->create(['name' => 'Second receivable control']);
    $this->customer->update(['receivable_account_id' => $secondControl->id]);
    $second = integrationSafetyInvoice(date: '2026-11-16');
    $latestControl = ChartOfAccount::factory()->asset()->create(['name' => 'Later contact override']);
    $this->customer->update(['receivable_account_id' => $latestControl->id]);
    $payment = Payment::factory()->create([
        'contact_id' => $this->customer->id, 'amount_centavos' => 130_000, 'payment_date' => '2026-11-17',
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id,
    ]);
    $payment = app(ApplyPaymentAllocations::class)->execute($payment, [
        ['invoice_id' => $first->id, 'amount_centavos' => 80_000],
        ['invoice_id' => $second->id, 'amount_centavos' => 50_000],
    ]);
    $payment = app(PostPayment::class)->execute($payment, $this->actor->id);
    $lines = $payment->journalEntry->lines;

    expect($lines->where('account_id', $firstControl)->sum('credit_centavos'))->toBe(80_000)
        ->and($lines->where('account_id', $secondControl->id)->sum('credit_centavos'))->toBe(50_000)
        ->and($lines->where('account_id', $latestControl->id)->count())->toBe(0)
        ->and($payment->journalEntry->total_debit_centavos)->toBe(130_000)
        ->and($payment->journalEntry->total_credit_centavos)->toBe(130_000)
        ->and($first->refresh()->amount_paid_centavos)->toBe(80_000)
        ->and($first->amount_credited_centavos)->toBe(20_000)
        ->and($first->balanceDue()->centavos())->toBe(0)
        ->and($second->refresh()->balanceDue()->centavos())->toBe(50_000);
});

it('refuses direct journal reversal routes for financial documents', function (string $kind): void {
    $invoice = integrationSafetyInvoice();
    $payment = integrationSafetyPayment($invoice, 30_000);
    $note = integrationSafetyCredit($invoice->refresh());
    $document = match ($kind) {
        'invoice' => $invoice,
        'payment' => $payment,
        'credit' => $note,
    };
    $entry = $document->journalEntry;
    $journalCount = JournalEntry::query()->count();
    $this->post(route('admin.journal-entries.reverse', $entry), [
        'reason' => 'Attempt a direct reversal', 'reversal_date' => '2026-11-22',
    ])->assertRedirect(route('admin.journal-entries.show', $entry))
        ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'original document'));

    expect($entry->refresh()->reversed_at)->toBeNull()
        ->and(JournalEntry::query()->count())->toBe($journalCount)
        ->and($invoice->refresh()->amount_paid_centavos)->toBe(30_000)
        ->and($invoice->amount_credited_centavos)->toBe(20_000)
        ->and($payment->refresh()->status)->toBe('posted')
        ->and($note->refresh()->status)->toBe('approved');
})->with(['invoice', 'payment', 'credit']);

it('refuses missing original control evidence instead of using a changed contact override', function (): void {
    $invoice = integrationSafetyInvoice();
    $payment = integrationSafetyPayment($invoice, 50_000, post: false);
    $replacement = ChartOfAccount::factory()->asset()->create();
    $this->customer->update(['receivable_account_id' => $replacement->id]);
    // Simulate incomplete legacy evidence without bypassing the production guard.
    DB::table('pas_journal_entry_lines')->where('journal_entry_id', $invoice->journal_entry_id)->where('line_number', 1)->delete();
    $journalCount = JournalEntry::query()->count();

    expect(fn () => app(PostPayment::class)->execute($payment, $this->actor->id))->toThrow(DomainException::class, 'control account evidence is missing');
    expect($payment->refresh()->status)->toBe('draft')->and($payment->journal_entry_id)->toBeNull()
        ->and(JournalEntry::query()->count())->toBe($journalCount)
        ->and($invoice->refresh()->amount_paid_centavos)->toBe(0);
});

it('uses the original payable account when the supplier mapping changes', function (): void {
    $supplier = Contact::factory()->supplier()->create();
    $bill = Invoice::factory()->purchase()->create(['contact_id' => $supplier->id, 'issue_date' => '2026-11-10']);
    InvoiceLine::factory()->forInvoice($bill)->create([
        'account_id' => ChartOfAccount::query()->where('code', '5300')->firstOrFail()->id,
        'quantity' => '1.0000', 'unit_price_centavos' => 100_000, 'tax_rate_id' => null,
    ]);
    $bill = app(ApproveInvoice::class)->execute($bill, $this->actor->id);
    $originalControl = $bill->journalEntry->lines()->where('line_number', 1)->firstOrFail()->account_id;
    $replacement = ChartOfAccount::factory()->liability()->create();
    $supplier->update(['payable_account_id' => $replacement->id]);
    $payment = Payment::factory()->create([
        'type' => Payment::TYPE_DISBURSEMENT, 'contact_id' => $supplier->id,
        'amount_centavos' => 100_000, 'payment_date' => '2026-11-11',
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id,
    ]);
    $payment = app(ApplyPaymentAllocations::class)->execute($payment, [['invoice_id' => $bill->id, 'amount_centavos' => 100_000]]);
    $payment = app(PostPayment::class)->execute($payment, $this->actor->id);
    expect($payment->journalEntry->lines()->where('account_id', $originalControl)->sum('debit_centavos'))->toBe(100_000)
        ->and($payment->journalEntry->lines()->where('account_id', $replacement->id)->exists())->toBeFalse()
        ->and($bill->refresh()->balanceDue()->centavos())->toBe(0);
});
