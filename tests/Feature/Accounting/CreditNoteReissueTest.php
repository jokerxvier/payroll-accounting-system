<?php

declare(strict_types=1);

use App\Actions\Accounting\ApplyCreditNote;
use App\Actions\Accounting\ApplyPaymentAllocations;
use App\Actions\Accounting\ApproveCreditNote;
use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Actions\Accounting\CreateInvoiceDraft;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\VoidAndReissueCreditNote;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00:00'));
    $this->seed(AccountingCatalogSeeder::class);
    $this->period = AccountingPeriod::factory()->create(['code' => 'REISSUE-CN', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->actor->syncRoles(['accountant']);
    $this->actingAs($this->actor);
    $this->customer = Contact::factory()->create(['name' => 'Fictional Tuition Customer', 'email' => 'payer@example.test']);
    $this->source = creditReissueInvoice($this->customer, $this->actor);
    $this->original = app(ApproveCreditNote::class)->execute(
        app(CreateCreditNoteDraft::class)->execute($this->source, ['issue_date' => '2026-11-22', 'amount_centavos' => 200_000, 'reason' => 'Original credit'], $this->actor->id),
        $this->actor->id, 1,
    );
    $this->payload = ['revision' => $this->original->revision, 'void_date' => '2026-11-30', 'reissue_reason' => 'Correct credit to PHP 2,500', 'issue_date' => '2026-11-30', 'amount_centavos' => 250_000, 'reason' => 'Corrected tuition credit', 'source_invoice_line_ids' => []];
    Mail::fake();
});

function creditReissueInvoice(Contact $contact, User $actor, int $amount = 2_000_000): Invoice
{
    $draft = app(CreateInvoiceDraft::class)->execute(['type' => 'sales', 'contact_id' => $contact->id, 'issue_date' => '2026-11-20', 'due_date' => '2026-11-30', 'is_vat_inclusive' => false], [[
        'description' => 'Fictional tuition', 'quantity' => '1', 'unit_price_centavos' => $amount,
        'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id, 'tax_rate_id' => null,
    ]]);

    return app(ApproveInvoice::class)->execute($draft, $actor->id);
}

it('previews replacement capacity including the credit to be voided without changing history', function (): void {
    $before = $this->original->getRawOriginal();
    $this->get(route('admin.credit-notes.reissue', $this->original))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/accounting/credit-notes/reissue')
        ->where('source_invoice.max_credit_centavos', 2_000_000)
        ->where('credit_note.total_centavos', 200_000)->where('reissuing', true));
    expect($this->original->fresh()->getRawOriginal())->toEqual($before)
        ->and($this->source->fresh()->amount_credited_centavos)->toBe(200_000);
});

it('atomically voids active uses and creates a new linked draft requiring approval', function (): void {
    $archive = DocumentArchive::query()->where('document_type', 'credit_note')->where('document_id', $this->original->id)->sole();
    $bytes = $archive->pdf_base64;
    $journals = JournalEntry::query()->count();
    $this->post(route('admin.credit-notes.reissue.store', $this->original), $this->payload)->assertSessionHasNoErrors();
    $replacement = $this->original->replacementCreditNote()->sole();
    expect($replacement->number)->not->toBe($this->original->number)
        ->and($replacement->status)->toBe('draft')->and($replacement->total_centavos)->toBe(250_000)
        ->and($replacement->currency)->toBe($this->original->currency)
        ->and($replacement->journal_entry_id)->toBeNull()
        ->and($replacement->reissue_reason)->toBe($this->payload['reissue_reason'])
        ->and($this->original->fresh()->status)->toBe('voided')
        ->and($this->original->fresh()->total_centavos)->toBe(200_000)
        ->and($this->original->allocations()->whereNull('reversal_date')->count())->toBe(0)
        ->and($this->source->fresh()->amount_credited_centavos)->toBe(0)
        ->and(JournalEntry::query()->count())->toBe($journals + 1)
        ->and($archive->fresh()->pdf_base64)->toBe($bytes);
    $this->get(route('admin.credit-notes.show', $replacement))->assertInertia(fn (Assert $page) => $page
        ->where('credit_note.reissue_source.id', $this->original->id)->where('credit_note.can.send', false));
    $this->get(route('admin.credit-notes.show', $this->original))->assertInertia(fn (Assert $page) => $page
        ->where('credit_note.reissue_replacement.id', $replacement->id)->where('credit_note.can.reissue', false));
    $this->post(route('admin.credit-notes.approve', $replacement), ['revision' => $replacement->revision])->assertSessionHasNoErrors();
    expect($replacement->fresh()->status)->toBe('approved')
        ->and($this->source->fresh()->amount_credited_centavos)->toBe(250_000);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('rolls the void and ledger reversal back when the replacement is invalid', function (array $change, string $field): void {
    $before = $this->original->getRawOriginal();
    $journals = JournalEntry::query()->count();
    $this->post(route('admin.credit-notes.reissue.store', $this->original), array_replace($this->payload, $change))->assertSessionHasErrors($field);
    expect($this->original->fresh()->getRawOriginal())->toEqual($before)
        ->and(CreditNote::query()->count())->toBe(1)
        ->and(JournalEntry::query()->count())->toBe($journals)
        ->and($this->source->fresh()->amount_credited_centavos)->toBe(200_000);
})->with([
    'over original cap' => [['amount_centavos' => 2_000_001], 'credit_note'],
    'foreign selected line' => [['source_invoice_line_ids' => [999999]], 'credit_note'],
    'stale revision' => [['revision' => 999], 'credit_note'],
    'missing reason' => [['reissue_reason' => ''], 'reissue_reason'],
    'replacement before void' => [['issue_date' => '2026-11-29'], 'issue_date'],
    'void before activity' => [['void_date' => '2026-11-21'], 'credit_note'],
]);

it('refuses a closed-period reversal without creating a replacement', function (): void {
    $this->period->forceFill(['status' => AccountingPeriod::STATUS_CLOSED])->save();
    $this->post(route('admin.credit-notes.reissue.store', $this->original), $this->payload)->assertSessionHasErrors('credit_note');
    expect($this->original->fresh()->status)->toBe('approved')->and(CreditNote::query()->count())->toBe(1);
});

it('cannot create another replacement on a duplicate submission', function (): void {
    $this->post(route('admin.credit-notes.reissue.store', $this->original), $this->payload)->assertSessionHasNoErrors();
    $this->post(route('admin.credit-notes.reissue.store', $this->original), $this->payload)->assertForbidden();
    expect(CreditNote::query()->where('replaces_credit_note_id', $this->original->id)->count())->toBe(1);
    expect(fn () => app(VoidAndReissueCreditNote::class)->execute($this->original->fresh(), $this->payload, $this->actor->id, $this->original->fresh()->revision, 'Duplicate', CarbonImmutable::parse('2026-11-30')))->toThrow(DomainException::class);
});

it('requires a posting role even when a user can create credit drafts', function (string $role): void {
    $this->actor->syncRoles([$role]);
    $this->get(route('admin.credit-notes.reissue', $this->original))->assertForbidden();
    $this->post(route('admin.credit-notes.reissue.store', $this->original), $this->payload)->assertForbidden();
    expect($this->original->fresh()->status)->toBe('approved');
})->with(['payroll-officer', 'auditor', 'employee']);

it('hides another school credit and rejects it at the action boundary', function (): void {
    $other = School::factory()->create();
    $note = $other->execute(fn () => CreditNote::factory()->create());
    $this->get(route('admin.credit-notes.reissue', $note))->assertNotFound();
    $this->post(route('admin.credit-notes.reissue.store', $note), $this->payload)->assertNotFound();
    expect(fn () => app(VoidAndReissueCreditNote::class)->execute($note, $this->payload, $this->actor->id, $note->revision, 'Wrong school', CarbonImmutable::parse('2026-11-30')))->toThrow(DomainException::class, 'organisation');
});

it('reverses credit on other invoices without altering a posted cash payment', function (): void {
    $source = creditReissueInvoice($this->customer, $this->actor);
    $payment = Payment::factory()->create(['contact_id' => $source->contact_id, 'payment_date' => '2026-11-21', 'amount_centavos' => 1_900_000, 'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id]);
    app(ApplyPaymentAllocations::class)->execute($payment, [['invoice_id' => $source->id, 'amount_centavos' => 1_900_000]]);
    $payment = app(PostPayment::class)->execute($payment->refresh(), $this->actor->id);
    $note = app(CreateCreditNoteDraft::class)->execute($source, ['issue_date' => '2026-11-22', 'amount_centavos' => 200_000, 'reason' => 'Credit with excess'], $this->actor->id);
    $note = app(ApproveCreditNote::class)->execute($note, $this->actor->id, 1);
    $target = creditReissueInvoice($this->customer, $this->actor, 500_000);
    $note = app(ApplyCreditNote::class)->execute($note, $target, 50_000, CarbonImmutable::parse('2026-11-23'), $this->actor->id);
    $cash = $payment->getRawOriginal();
    $this->post(route('admin.credit-notes.reissue.store', $note), [...$this->payload, 'revision' => $note->revision])->assertSessionHasNoErrors();
    expect($note->allocations()->whereNull('reversal_date')->count())->toBe(0)
        ->and($source->fresh()->amount_credited_centavos)->toBe(0)->and($target->fresh()->amount_credited_centavos)->toBe(0)
        ->and($source->fresh()->amount_paid_centavos)->toBe(1_900_000)
        ->and($payment->fresh()->getRawOriginal())->toEqual($cash);
});
