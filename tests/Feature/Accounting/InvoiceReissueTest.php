<?php

declare(strict_types=1);

use App\Actions\Accounting\ApplyPaymentAllocations;
use App\Actions\Accounting\ApproveCreditNote;
use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Actions\Accounting\CreateInvoiceDraft;
use App\Actions\Accounting\GenerateDueInvoices;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\SendInvoiceEmail;
use App\Actions\Accounting\StartInvoiceSchedule;
use App\Actions\Accounting\VoidAndReissueInvoice;
use App\Mail\InvoiceIssuedMail;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStudent;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\InvoiceReissueRules;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    School::current()->forceFill(['base_currency' => 'AED'])->save();
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'REISSUE-2026-11', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->actor->syncRoles(['accountant']);
    $this->actingAs($this->actor);
    $this->customer = Contact::factory()->create(['email' => 'payer@example.test']);
    $this->income = ChartOfAccount::query()->where('code', '4100')->firstOrFail();
});

function reissueSource(bool $approved = true): Invoice
{
    $data = [
        'type' => Invoice::TYPE_SALES, 'contact_id' => test()->customer->id,
        'reference' => 'ORIGINAL-REF', 'issue_date' => '2026-11-10', 'due_date' => '2026-11-17',
        'is_vat_inclusive' => false, 'notes' => 'Internal note', 'terms' => 'Pay within seven days',
    ];
    $invoice = app(CreateInvoiceDraft::class)->execute($data, [[
        'description' => 'Original monthly tuition', 'quantity' => '1.0000',
        'unit_price_centavos' => 100_000, 'account_id' => test()->income->id, 'tax_rate_id' => null,
    ]]);

    return $approved ? app(ApproveInvoice::class)->execute($invoice, test()->actor->id) : $invoice;
}

/** @return array<string, mixed> */
function reissuePayload(Invoice $source, array $overrides = []): array
{
    return array_replace([
        'type' => 'sales', 'contact_id' => $source->contact_id, 'lms_student_id' => $source->lms_student_id,
        'reference' => $source->reference, 'issue_date' => $source->issue_date->toDateString(),
        'due_date' => $source->due_date?->toDateString(), 'is_vat_inclusive' => $source->is_vat_inclusive,
        'notes' => $source->notes, 'terms' => $source->terms, 'reason' => 'Correct tuition amount', 'reversal_date' => '2026-11-20',
        'repeat' => false, 'recurrence' => null,
        'lines' => $source->lines()->get()->map(fn ($line): array => [
            'description' => $line->description, 'quantity' => (string) $line->quantity,
            'unit_price_centavos' => $line->unit_price_centavos, 'account_id' => $line->account_id, 'tax_rate_id' => $line->tax_rate_id,
        ])->all(),
    ], $overrides);
}

function reissuePayment(Invoice $invoice): Payment
{
    $payment = Payment::factory()->create([
        'contact_id' => $invoice->contact_id, 'amount_centavos' => 10_000, 'payment_date' => '2026-11-15',
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id,
    ]);
    app(ApplyPaymentAllocations::class)->execute($payment, [['invoice_id' => $invoice->id, 'amount_centavos' => 10_000]]);

    return app(PostPayment::class)->execute($payment, test()->actor->id);
}

it('loads copied details without changing the original invoice', function (): void {
    $source = reissueSource();
    $before = $source->getRawOriginal();
    $this->get(route('admin.invoices.reissue', $source))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/accounting/invoices/reissue')->where('invoice.id', $source->id)
        ->where('invoice.number', $source->number)->where('invoice.contact_id', $this->customer->id)
        ->where('invoice.reference', 'ORIGINAL-REF')->where('invoice.notes', 'Internal note')
        ->where('invoice.terms', 'Pay within seven days')->where('invoice.issue_date', '2026-11-10')
        ->where('invoice.due_date', '2026-11-17')->where('invoice.lines.0.unit_price_centavos', 100_000)
        ->where('invoice.lines.0.description', 'Original monthly tuition')->has('defaultReversalDate'));
    expect($source->fresh()->getRawOriginal())->toBe($before)->and(Invoice::query()->count())->toBe(1);
});

it('atomically voids the source and creates a corrected numbered draft with permanent links', function (): void {
    $source = reissueSource();
    $originalLines = $source->lines()->get()->toArray();
    $archive = DocumentArchive::query()->firstOrFail();
    $originalArchive = $archive->getRawOriginal();
    $payload = reissuePayload($source, [
        'reason' => '  Correct tuition amount  ', 'currency' => 'USD', 'status' => 'approved',
        'number' => $source->number, 'pay_token' => 'forged', 'amount_paid_centavos' => 120_050,
        'approved_at' => now()->toIso8601String(), 'sent_to' => 'forged@example.test',
    ]);
    $payload['lines'][0]['unit_price_centavos'] = 120_050;
    $payload['lines'][0]['description'] = 'Corrected tuition';
    $this->post(route('admin.invoices.reissue.store', $source), $payload)->assertRedirect()->assertSessionHasNoErrors();
    $replacement = $source->replacementInvoice()->firstOrFail();

    expect($source->refresh()->status)->toBe('voided')->and($source->void_reason)->toBe('Correct tuition amount')
        ->and($source->void_date->toDateString())->toBe('2026-11-20')->and($source->voided_by_user_id)->toBe($this->actor->id)
        ->and($source->total_centavos)->toBe(100_000)->and($source->lines()->get()->toArray())->toBe($originalLines)
        ->and($archive->fresh()->getRawOriginal())->toBe($originalArchive)
        ->and($replacement->status)->toBe('draft')->and($replacement->currency)->toBe('AED')
        ->and($replacement->number)->not->toBe($source->number)->and($replacement->number)->not->toBeNull()
        ->and($replacement->replacesInvoice->id)->toBe($source->id)->and($replacement->reissue_reason)->toBe('Correct tuition amount')
        ->and($replacement->total_centavos)->toBe(120_050)->and($replacement->lines()->first()->description)->toBe('Corrected tuition')
        ->and($replacement->approved_at)->toBeNull()->and($replacement->journal_entry_id)->toBeNull()
        ->and($replacement->sent_at)->toBeNull()->and($replacement->sent_to)->toBeNull()->and($replacement->pay_token)->toBeNull()
        ->and($replacement->amount_paid_centavos)->toBe(0)->and($replacement->amount_credited_centavos)->toBe(0)
        ->and(JournalEntry::query()->count())->toBe(2);

    $this->get(route('admin.invoices.show', $source))->assertInertia(fn (Assert $page) => $page
        ->where('invoice.reissue_replacement.id', $replacement->id)->where('invoice.can.reissue', false));
    $this->get(route('admin.invoices.show', $replacement))->assertInertia(fn (Assert $page) => $page
        ->where('invoice.reissue_source.id', $source->id)->where('invoice.can.send', false)
        ->where('invoice.can.delete', false)->where('invoice.can.approve', true));
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('requires approval before sending even for a platform administrator', function (): void {
    $source = reissueSource();
    $replacement = app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source), $this->actor->id);
    $this->actor->syncRoles(['platform-admin']);
    $this->post(route('admin.invoices.send', $replacement), ['email' => 'payer@example.test'])->assertForbidden();
    expect(fn () => app(SendInvoiceEmail::class)->execute($replacement, 'payer@example.test'))->toThrow(DomainException::class);
    Mail::assertNothingQueued();

    $this->post(route('admin.invoices.approve', $replacement))->assertSessionHas('success');
    Mail::assertNothingQueued();
    $this->post(route('admin.invoices.send', $replacement), ['email' => 'payer@example.test', 'intent' => 'initial'])->assertSessionHas('success');
    Mail::assertQueued(InvoiceIssuedMail::class, 1);
    expect($replacement->fresh()->status)->toBe('sent');
});

it('keeps original send history while the replacement starts with no delivery or pay token', function (): void {
    $source = reissueSource();
    app(SendInvoiceEmail::class)->execute($source, 'payer@example.test');
    $source->refresh();
    $token = $source->pay_token;
    $sentAt = $source->sent_at->toIso8601String();
    expect($token)->not->toBeNull()->and($source->status)->toBe('sent');

    $replacement = app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source), $this->actor->id);
    expect($source->fresh()->sent_at->toIso8601String())->toBe($sentAt)
        ->and($source->fresh()->sent_to)->toBe('payer@example.test')
        ->and($replacement->sent_at)->toBeNull()->and($replacement->sent_to)->toBeNull()
        ->and($replacement->pay_token)->toBeNull()->and($replacement->status)->toBe('draft');
    $this->get(route('public.pay.show', ['slug' => School::current()->slug, 'token' => $token]))->assertNotFound();
    Mail::assertQueued(InvoiceIssuedMail::class, 1);
});

it('requires both invoice creation and ledger-void authority', function (string $role): void {
    $source = reissueSource();
    $this->actor->syncRoles([$role]);
    $this->get(route('admin.invoices.reissue', $source))->assertForbidden();
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source))->assertForbidden();
    expect($source->fresh()->status)->toBe('approved')->and(Invoice::query()->count())->toBe(1);
})->with(['payroll-officer', 'auditor', 'hr', 'employee']);

it('honours an explicitly denied create or void ability', function (string $ability): void {
    $source = reissueSource();
    Gate::before(fn ($user, string $requested) => $requested === $ability ? false : null);
    $this->get(route('admin.invoices.reissue', $source))->assertForbidden();
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source))->assertForbidden();
})->with(['create', 'void']);

it('rejects missing blank or excessive reasons without changing anything', function (mixed $reason): void {
    $source = reissueSource();
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source, ['reason' => $reason]))->assertSessionHasErrors('reason');
    expect($source->fresh()->status)->toBe('approved')->and(Invoice::query()->count())->toBe(1)->and(JournalEntry::query()->count())->toBe(1);
})->with([null, '', '   ', str_repeat('x', 256)]);

it('validates required reasons at the action boundary too', function (): void {
    $source = reissueSource();
    expect(fn () => app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source, ['reason' => '  ']), $this->actor->id))->toThrow(DomainException::class);
    expect($source->fresh()->status)->toBe('approved');
});

it('rejects invalid or preceding void dates', function (mixed $date): void {
    $source = reissueSource();
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source, ['reversal_date' => $date]))->assertSessionHasErrors('reversal_date');
    expect($source->fresh()->status)->toBe('approved');
})->with([null, 'invalid', '2026-11-09', '2026-02-31']);

it('keeps the source intact when the chosen reversal period is closed', function (): void {
    $source = reissueSource();
    AccountingPeriod::query()->update(['status' => AccountingPeriod::STATUS_CLOSED]);
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source))->assertSessionHasErrors('reissue');
    expect($source->fresh()->status)->toBe('approved')->and($source->fresh()->journalEntry->reversed_at)->toBeNull()
        ->and(Invoice::query()->count())->toBe(1)->and(JournalEntry::query()->count())->toBe(1);
});

it('allows an open reversal period after the original accounting period closed', function (): void {
    $source = reissueSource();
    AccountingPeriod::query()->update(['status' => AccountingPeriod::STATUS_CLOSED]);
    AccountingPeriod::factory()->create(['code' => 'REISSUE-2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source, [
        'reversal_date' => '2026-12-01', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-08',
    ]))->assertSessionHasNoErrors();
    expect($source->refresh()->status)->toBe('voided')->and($source->replacementInvoice->issue_date->toDateString())->toBe('2026-12-01');
});

it('rolls back the void and reversal when replacement line creation fails', function (): void {
    $source = reissueSource();
    $payload = reissuePayload($source);
    $payload['lines'][0]['account_id'] = 999999;
    expect(fn () => app(VoidAndReissueInvoice::class)->execute($source, $payload, $this->actor->id))->toThrow(QueryException::class);
    expect($source->fresh()->status)->toBe('approved')->and($source->fresh()->journalEntry->reversed_at)->toBeNull()
        ->and($source->fresh()->void_date)->toBeNull()->and(Invoice::query()->count())->toBe(1)->and(JournalEntry::query()->count())->toBe(1);
});

it('prevents duplicate replacement from repeated or stale requests', function (): void {
    $source = reissueSource();
    $payload = reissuePayload($source);
    $replacement = app(VoidAndReissueInvoice::class)->execute($source, $payload, $this->actor->id);
    $this->post(route('admin.invoices.reissue.store', $source), $payload)->assertForbidden();
    expect(fn () => app(VoidAndReissueInvoice::class)->execute($source, $payload, $this->actor->id))->toThrow(DomainException::class);
    expect(Invoice::query()->count())->toBe(2)->and($source->replacementInvoice()->value('id'))->toBe($replacement->id)
        ->and(JournalEntry::query()->count())->toBe(2);
});

it('rechecks a stale source after a payment was posted', function (): void {
    $stale = reissueSource();
    $payload = reissuePayload($stale);
    reissuePayment($stale->fresh());
    expect(fn () => app(VoidAndReissueInvoice::class)->execute($stale, $payload, $this->actor->id))->toThrow(DomainException::class);
    $this->post(route('admin.invoices.reissue.store', $stale), $payload)->assertForbidden();
    expect($stale->fresh()->status)->toBe('partially_paid')->and(Invoice::query()->count())->toBe(1);
});

it('refuses active credit history', function (): void {
    $source = reissueSource();
    $note = app(CreateCreditNoteDraft::class)->execute($source, [
        'issue_date' => '2026-11-15', 'amount_centavos' => 20_000, 'reason' => 'Service credit', 'source_invoice_line_ids' => [],
    ], $this->actor->id);
    app(ApproveCreditNote::class)->execute($note, $this->actor->id, $note->revision);
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source))->assertForbidden();
    expect(fn () => app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source), $this->actor->id))->toThrow(DomainException::class);
});

it('blocks draft voided purchase and opening sources even for platform admins', function (string $kind): void {
    $source = reissueSource(false);
    $attributes = match ($kind) {
        'draft' => [], 'voided' => ['status' => 'voided'], 'purchase' => ['status' => 'approved', 'type' => 'purchase'],
        'opening' => ['status' => 'approved', 'is_opening_item' => true],
    };
    $source->forceFill($attributes)->save();
    $this->actor->syncRoles(['platform-admin']);
    $this->get(route('admin.invoices.reissue', $source))->assertForbidden();
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source))->assertForbidden();
})->with(['draft', 'voided', 'purchase', 'opening']);

it('preserves recurring claims and future schedules and never automatically emails a replacement', function (): void {
    $source = reissueSource(false);
    $schedule = app(StartInvoiceSchedule::class)->execute($source, ['frequency' => 'monthly']);
    $source->forceFill(['recurring_invoice_id' => $schedule->id])->save();
    $source = app(ApproveInvoice::class)->execute($source, $this->actor->id);
    $scheduleBefore = $schedule->fresh()->getRawOriginal();
    $claimBefore = $schedule->periods()->firstOrFail()->getRawOriginal();
    $replacement = app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source), $this->actor->id);
    expect($replacement->recurring_invoice_id)->toBeNull()->and($schedule->fresh()->getRawOriginal())->toBe($scheduleBefore)
        ->and($schedule->periods()->firstOrFail()->getRawOriginal())->toBe($claimBefore)
        ->and(app(GenerateDueInvoices::class)->execute(CarbonImmutable::parse('2026-11-30'))['generated'])->toBe(0);
    $this->post(route('admin.invoices.approve', $replacement))->assertSessionHas('success');
    Mail::assertNothingQueued();
});

it('refuses creating another schedule through a replacement request', function (): void {
    $source = reissueSource();
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source, ['repeat' => true, 'recurrence' => ['frequency' => 'monthly']]))
        ->assertSessionHasErrors(['repeat', 'recurrence']);
    expect($source->fresh()->status)->toBe('approved');
});

it('keeps replacement links and reasons immutable and blocks deletion through every role', function (): void {
    $source = reissueSource();
    $replacement = app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source), $this->actor->id);
    $this->actor->syncRoles(['platform-admin']);
    $this->delete(route('admin.invoices.destroy', $replacement))->assertForbidden();
    expect(fn () => $replacement->delete())->toThrow(DomainException::class)
        ->and(fn () => $replacement->forceFill(['replaces_invoice_id' => null])->save())->toThrow(DomainException::class)
        ->and(fn () => $replacement->fresh()->forceFill(['reissue_reason' => 'Rewritten history'])->save())->toThrow(DomainException::class);
    $this->put(route('admin.invoices.update', $replacement), reissuePayload($source, ['replaces_invoice_id' => null, 'reissue_reason' => 'Forged']))->assertSessionHasNoErrors();
    expect($replacement->fresh()->replaces_invoice_id)->toBe($source->id)->and($replacement->fresh()->reissue_reason)->toBe('Correct tuition amount');
});

it('allows a later correction to form a linked chain after the replacement is approved', function (): void {
    $source = reissueSource();
    $first = app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source), $this->actor->id);
    $first = app(ApproveInvoice::class)->execute($first, $this->actor->id);
    $second = app(VoidAndReissueInvoice::class)->execute($first, reissuePayload($first), $this->actor->id);
    expect($source->replacementInvoice->id)->toBe($first->id)->and($first->fresh()->replacementInvoice->id)->toBe($second->id)
        ->and($second->replaces_invoice_id)->toBe($first->id)->and($second->status)->toBe('draft');
});

it('prevents a replacement from becoming a supplier bill through ordinary update', function (): void {
    $source = reissueSource();
    $replacement = app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source), $this->actor->id);
    $this->customer->update(['is_supplier' => true]);
    $this->put(route('admin.invoices.update', $replacement), reissuePayload($replacement, ['type' => 'purchase']))->assertSessionHasErrors('type');
    expect(fn () => $replacement->forceFill(['type' => 'purchase'])->save())->toThrow(DomainException::class);
    expect($replacement->fresh()->type)->toBe('sales');
});

it('refuses cross school source and replacement references', function (): void {
    $source = reissueSource();
    $payload = reissuePayload($source);
    $other = School::factory()->create(['base_currency' => 'AED']);
    $other->makeCurrent();
    expect(app(InvoiceReissueRules::class)->refusal($source))->not->toBeNull()
        ->and(fn () => app(VoidAndReissueInvoice::class)->execute($source, $payload, $this->actor->id))->toThrow(DomainException::class);
    $contact = Contact::factory()->create();
    expect(fn () => Invoice::factory()->create(['contact_id' => $contact->id, 'replaces_invoice_id' => $source->id]))->toThrow(DomainException::class);
    expect(Invoice::withoutGlobalScopes()->count())->toBe(1);
});

it('preserves the student snapshot when copying the same student', function (): void {
    $source = reissueSource(false);
    ContactStudent::create(['contact_id' => $source->contact_id, 'lms_student_id' => 551, 'student_name' => 'Current Student Name']);
    $source->forceFill(['lms_student_id' => 551, 'student_name' => 'Original Student Name'])->save();
    $source = app(ApproveInvoice::class)->execute($source, $this->actor->id);
    $replacement = app(VoidAndReissueInvoice::class)->execute($source, reissuePayload($source), $this->actor->id);
    expect($replacement->lms_student_id)->toBe(551)->and($replacement->student_name)->toBe('Original Student Name');
});

it('validates the corrected customer and accounts before voiding the original', function (): void {
    $source = reissueSource();
    $payload = reissuePayload($source);
    $payload['contact_id'] = 999999;
    $payload['lines'][0]['account_id'] = 999999;
    $this->post(route('admin.invoices.reissue.store', $source), $payload)->assertSessionHasErrors(['contact_id', 'lines.0.account_id']);
    expect($source->fresh()->status)->toBe('approved')->and(Invoice::query()->count())->toBe(1)->and(JournalEntry::query()->count())->toBe(1);
});

it('does not accept a void date before the original ledger posting', function (): void {
    $source = reissueSource();
    DB::table('pas_journal_entries')->where('id', $source->journal_entry_id)->update(['date' => '2026-11-21']);
    $this->post(route('admin.invoices.reissue.store', $source), reissuePayload($source))->assertSessionHasErrors('reissue');
    expect($source->fresh()->status)->toBe('approved')->and(Invoice::query()->count())->toBe(1);
});

it('conceals another schools source invoice at the routes', function (): void {
    $school = School::current();
    $other = School::factory()->create(['base_currency' => 'AED']);
    $foreign = $other->execute(fn () => Invoice::factory()->create());
    $school->makeCurrent();
    $this->actor->syncRoles(['platform-admin']);
    $this->get(route('admin.invoices.reissue', $foreign))->assertNotFound();
    $this->post(route('admin.invoices.reissue.store', $foreign), [])->assertNotFound();
});
