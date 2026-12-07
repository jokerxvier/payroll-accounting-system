<?php

declare(strict_types=1);

use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateInvoiceDraft;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\SaveContactStatement;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\AuditLog;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementArchive;
use App\Models\Pas\InternalNumberCounter;
use App\Models\Pas\Invoice;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\ContactStatementDocuments;
use App\Services\Accounting\Reports\ContactStatementService;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 10:15:00'));
    $this->seed(AccountingCatalogSeeder::class);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->customer = Contact::factory()->create(['name' => 'Statement Customer', 'email' => 'private@example.test']);
    $this->period = AccountingPeriod::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
    $this->from = CarbonImmutable::parse('2026-11-01');
    $this->to = CarbonImmutable::parse('2026-11-30');
    $invoice = app(CreateInvoiceDraft::class)->execute([
        'type' => 'sales', 'contact_id' => $this->customer->id, 'issue_date' => '2026-11-10', 'due_date' => '2026-11-30', 'is_vat_inclusive' => false,
    ], [['description' => 'Synthetic statement charge', 'quantity' => 1, 'unit_price_centavos' => 100000, 'account_id' => ChartOfAccount::query()->where('code', '4100')->value('id'), 'tax_rate_id' => null]]);
    $this->invoice = app(ApproveInvoice::class)->execute($invoice, $this->actor->id);
});

function savedStatementPreview(): array
{
    return app(ContactStatementService::class)->build(test()->customer, 'customer', test()->from, test()->to);
}

function saveStatementFixture(?string $key = null, ?string $fingerprint = null): ContactStatement
{
    return app(SaveContactStatement::class)->execute(test()->customer, 'customer', test()->from, test()->to, test()->actor->id, $fingerprint ?? savedStatementPreview()['source_fingerprint'], $key ?? (string) Str::uuid());
}

function statementFinancialRows(): array
{
    $rows = [];
    foreach (['pas_schools', 'pas_invoices', 'pas_invoice_lines', 'pas_payments', 'pas_payment_allocations', 'pas_journal_entries', 'pas_journal_entry_lines', 'pas_credit_notes', 'pas_credit_note_allocations'] as $table) {
        $rows[$table] = DB::table($table)->orderBy('id')->get()->toJson();
    }

    return $rows;
}

it('saves both immutable formats without changing source financial history', function (): void {
    $before = statementFinancialRows();
    $statement = saveStatementFixture();
    expect($statement->number)->toBe('SOA-2026-00001')
        ->and($statement->snapshot['closing']['net_centavos'])->toBe(100000)
        ->and(ContactStatementArchive::query()->count())->toBe(1)
        ->and(app(ContactStatementDocuments::class)->bytes($statement, 'pdf'))->toStartWith('%PDF-')
        ->and(app(ContactStatementDocuments::class)->bytes($statement, 'xlsx'))->toStartWith('PK')
        ->and(statementFinancialRows())->toBe($before);
    expect(fn () => $statement->update(['number' => 'CHANGED']))->toThrow(DomainException::class);
    expect(fn () => $statement->delete())->toThrow(DomainException::class);
});

it('deduplicates retries while allowing deliberate new issued versions', function (): void {
    $key = (string) Str::uuid();
    $first = saveStatementFixture($key);
    expect(saveStatementFixture($key)->id)->toBe($first->id)
        ->and(ContactStatement::query()->count())->toBe(1)
        ->and(ContactStatementArchive::query()->count())->toBe(1);
    $next = saveStatementFixture();
    expect($next->number)->toBe('SOA-2026-00002')->and($next->id)->not->toBe($first->id);
    expect(fn () => saveStatementFixture($key, hash('sha256', 'different')))->toThrow(DomainException::class, 'different statement');
});

it('refuses a stale preview and keeps the earlier issued version after backdating', function (): void {
    $oldPreview = savedStatementPreview();
    $old = saveStatementFixture();
    $originalPdf = app(ContactStatementDocuments::class)->bytes($old, 'pdf');
    $payment = Payment::factory()->create(['contact_id' => $this->customer->id, 'payment_date' => '2026-11-20', 'amount_centavos' => 20000,
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->value('id')]);
    app(PostPayment::class)->execute($payment, $this->actor->id);
    expect(fn () => saveStatementFixture(null, $oldPreview['source_fingerprint']))->toThrow(DomainException::class, 'changed since your preview');
    $new = saveStatementFixture();
    expect($new->snapshot['closing']['net_centavos'])->toBe(80000)
        ->and($new->snapshot['closing']['unpaid_centavos'])->toBe(100000)
        ->and($new->snapshot['closing']['advance_centavos'])->toBe(20000)
        ->and($old->fresh()->snapshot['closing']['net_centavos'])->toBe(100000)
        ->and(app(ContactStatementDocuments::class)->bytes($old, 'pdf'))->toBe($originalPdf);
});

it('blocks issuing incomplete evidence but permits its internal preview', function (): void {
    Invoice::factory()->approved(5000, 0)->create(['contact_id' => $this->customer->id, 'issue_date' => '2026-11-12']);
    expect(savedStatementPreview()['blocking_errors'])->not->toBeEmpty();
    expect(fn () => saveStatementFixture())->toThrow(DomainException::class, 'history issues');
    expect(ContactStatement::query()->count())->toBe(0)->and(ContactStatementArchive::query()->count())->toBe(0);
});

it('rolls back numbering and issued copies on archive failure without changing financials', function (): void {
    $before = statementFinancialRows();
    $count = InternalNumberCounter::query()->count();
    ContactStatementArchive::creating(fn () => throw new RuntimeException('Synthetic statement archive failure'));
    try {
        expect(fn () => saveStatementFixture())->toThrow(RuntimeException::class, 'Synthetic statement');
        expect(ContactStatement::query()->count())->toBe(0)->and(ContactStatementArchive::query()->count())->toBe(0)
            ->and(InternalNumberCounter::query()->count())->toBe($count)->and(statementFinancialRows())->toBe($before);
    } finally {
        ContactStatementArchive::flushEventListeners();
        ContactStatementArchive::clearBootedModels();
    }
    expect(saveStatementFixture()->number)->toBe('SOA-2026-00001');
});

it('allows statements in closed periods and encrypts customer snapshots without audit leakage', function (): void {
    $this->period->update(['status' => 'closed']);
    $statement = saveStatementFixture();
    expect($statement->getRawOriginal('snapshot'))->not->toContain('private@example.test')
        ->and($statement->toArray())->not->toHaveKeys(['snapshot', 'creation_key'])
        ->and(AuditLog::query()->where('auditable_type', ContactStatement::class)->get()->toJson())->not->toContain('private@example.test')
        ->and($this->period->fresh()->status)->toBe('closed');
});

it('requires the current tenant even when retrying an existing statement', function (): void {
    $key = (string) Str::uuid();
    $fingerprint = savedStatementPreview()['source_fingerprint'];
    saveStatementFixture($key, $fingerprint);
    $other = School::factory()->create();
    $other->makeCurrent();
    expect(fn () => saveStatementFixture($key, $fingerprint))->toThrow(DomainException::class, 'organisation');
    School::forgetCurrent();
    expect(fn () => saveStatementFixture($key, $fingerprint))->toThrow(DomainException::class, 'organisation');
});
