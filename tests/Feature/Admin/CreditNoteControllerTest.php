<?php

declare(strict_types=1);

use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteDelivery;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'CN-2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
    $this->officer = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->officer->syncRoles(['payroll-officer']);
    $this->approver = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->approver->syncRoles(['accountant']);
    $this->source = Invoice::factory()->create(['type' => 'sales', 'issue_date' => '2026-11-01', 'is_vat_inclusive' => false]);
    InvoiceLine::factory()->create(['invoice_id' => $this->source->id, 'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id, 'tax_rate_id' => null, 'quantity' => '1.0000', 'unit_price_centavos' => 100000]);
    $this->source = app(ApproveInvoice::class)->execute($this->source, $this->approver->id);
    $this->payload = ['source_invoice_id' => $this->source->id, 'issue_date' => '2026-11-02', 'amount_centavos' => 20000, 'reason' => 'Partial service credit', 'source_invoice_line_ids' => []];
});

it('creates a draft from an invoice and exposes the simple review page', function (): void {
    $this->actingAs($this->officer)->get(route('admin.credit-notes.create', ['source_invoice_id' => $this->source->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/accounting/credit-notes/create')->where('source_invoice.max_credit_centavos', 100000));
    $this->post(route('admin.credit-notes.store'), $this->payload)->assertSessionHasNoErrors();
    $note = CreditNote::query()->sole();
    expect($note->status)->toBe('draft')->and($this->source->fresh()->amount_credited_centavos)->toBe(0);
    $this->get(route('admin.credit-notes.show', $note))->assertOk()->assertInertia(fn (Assert $page) => $page->where('credit_note.total_centavos', 20000)->where('credit_note.can.approve', false));
});

it('requires accounting approval and preserves the issued invoice', function (): void {
    $note = app(CreateCreditNoteDraft::class)->execute($this->source, $this->payload, $this->officer->id);
    $before = $this->source->only(['number', 'total_centavos', 'vat_centavos', 'issue_date', 'approved_at', 'journal_entry_id']);
    $this->actingAs($this->officer)->post(route('admin.credit-notes.approve', $note), ['revision' => $note->revision])->assertForbidden();
    $this->actingAs($this->approver)->post(route('admin.credit-notes.approve', $note), ['revision' => $note->revision])->assertSessionHasNoErrors();
    expect($note->fresh()->status)->toBe('approved')->and($this->source->fresh()->only(array_keys($before)))->toEqual($before)
        ->and($this->source->fresh()->amount_paid_centavos)->toBe(0)->and($this->source->fresh()->amount_credited_centavos)->toBe(20000);
    $this->get(route('admin.credit-notes.pdf', $note))->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('rejects cross-school source references and hides credit routes', function (): void {
    $other = School::factory()->create();
    $foreign = $other->execute(fn () => Invoice::factory()->create());
    $this->actingAs($this->officer)->post(route('admin.credit-notes.store'), [...$this->payload, 'source_invoice_id' => $foreign->id])->assertSessionHasErrors('source_invoice_id');
    $this->get(route('admin.credit-notes.create', ['source_invoice_id' => $foreign->id]))->assertNotFound();
});

it('keeps stale draft edits from overwriting a reviewed credit', function (): void {
    $note = app(CreateCreditNoteDraft::class)->execute($this->source, $this->payload, $this->officer->id);
    $this->actingAs($this->officer)->put(route('admin.credit-notes.update', $note), [...$this->payload, 'revision' => 999])->assertSessionHasErrors('credit_note');
    expect($note->fresh()->revision)->toBe($note->revision);
});

it('gives auditors read-only credit access', function (): void {
    $auditor = User::factory()->withoutLmsMirror()->create()->refresh();
    $auditor->syncRoles(['auditor']);
    $this->actingAs($auditor)->get(route('admin.credit-notes.index'))->assertOk();
    $this->post(route('admin.credit-notes.store'), $this->payload)->assertForbidden();
});

it('limits document numbering changes to administrators', function (): void {
    $this->actingAs($this->officer)->get(route('admin.document-numbering.index'))->assertForbidden();
    $admin = User::factory()->withoutLmsMirror()->create()->refresh();
    $admin->syncRoles(['super-admin']);
    $this->actingAs($admin)->get(route('admin.document-numbering.index'))->assertOk();
    $this->patch(route('admin.document-numbering.update'), ['type' => 'credit_note', 'prefix' => 'CN', 'padding' => 5, 'reset_annually' => true, 'next_number' => 50, 'year' => 2026])->assertSessionHasNoErrors();
});

it('supports draft editing, approval, application reversal, reuse and cancellation through the endpoints', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 23:30:00', 'UTC'));
    $note = app(CreateCreditNoteDraft::class)->execute($this->source, $this->payload, $this->officer->id);
    $this->actingAs($this->officer)->get(route('admin.credit-notes.edit', $note))->assertOk();
    $this->put(route('admin.credit-notes.update', $note), [...$this->payload, 'amount_centavos' => 25000, 'revision' => $note->revision])->assertSessionHasNoErrors();
    $note->refresh();
    $this->actingAs($this->approver)->post(route('admin.credit-notes.approve', $note), ['revision' => $note->revision])->assertSessionHasNoErrors();
    $note->refresh();
    $allocation = $note->allocations()->sole();
    $this->actingAs($this->officer)->post(route('admin.credit-notes.allocations.reverse', [$note, $allocation]), ['revision' => $note->revision, 'reversal_date' => '2026-11-03', 'reason' => 'Apply a smaller amount'])->assertSessionHasNoErrors();
    $note->refresh();
    expect($note->availableCentavos())->toBe(25000)->and($this->source->fresh()->amount_credited_centavos)->toBe(0);
    $this->post(route('admin.credit-notes.allocate', $note), ['revision' => $note->revision, 'invoice_id' => $this->source->id, 'amount_centavos' => 10000, 'allocation_date' => '2026-11-04'])->assertSessionHasNoErrors();
    $note->refresh();
    expect($this->source->fresh()->amount_credited_centavos)->toBe(10000);
    $this->actingAs($this->approver)->post(route('admin.credit-notes.void', $note), ['revision' => $note->revision, 'void_date' => '2026-11-05', 'reason' => 'Credit cancelled'])->assertSessionHasNoErrors();
    expect($note->fresh()->status)->toBe('voided')->and($this->source->fresh()->amount_credited_centavos)->toBe(0);
});

it('tracks manual email attempts and makes repeated requests idempotent', function (): void {
    Queue::fake();
    $note = app(CreateCreditNoteDraft::class)->execute($this->source, $this->payload, $this->officer->id);
    $this->actingAs($this->approver)->post(route('admin.credit-notes.approve', $note), ['revision' => $note->revision])->assertSessionHasNoErrors();
    $note->refresh();
    $data = ['revision' => $note->revision, 'email' => 'demo@example.test', 'idempotency_key' => (string) Str::uuid()];
    $this->actingAs($this->officer)->post(route('admin.credit-notes.send', $note), $data)->assertSessionHasNoErrors();
    $this->post(route('admin.credit-notes.send', $note), $data)->assertSessionHasNoErrors();
    expect(CreditNoteDelivery::query()->where('credit_note_id', $note->id)->count())->toBe(1);
    $this->get(route('admin.credit-notes.show', $note))->assertOk()->assertInertia(fn (Assert $page) => $page->where('credit_note.latest_delivery.recipient', 'demo@example.test'));
});
