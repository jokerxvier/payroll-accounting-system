<?php

declare(strict_types=1);

use App\Actions\Accounting\ApplyPaymentAllocations;
use App\Actions\Accounting\ApproveCreditNote;
use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Actions\Accounting\CreateInvoiceDraft;
use App\Actions\Accounting\PostPayment;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\Mail;

it('reviews and creates a linked replacement credit without sending or issuing it automatically', function (): void {
    useLmsSqliteMirror();
    $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00:00', 'Asia/Manila'));
    School::current()->forceFill(['name' => 'PHP Demo School', 'base_currency' => 'PHP', 'currency_display' => 'code'])->save();
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => '2026-11', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $actor = User::factory()->withoutLmsMirror()->create();
    $actor->syncRoles(['accountant']);
    $this->actingAs($actor);
    $contact = Contact::factory()->customer()->create(['name' => 'Demo Family — Tuition Example', 'email' => 'family@example.test']);
    $invoice = app(CreateInvoiceDraft::class)->execute(['type' => 'sales', 'contact_id' => $contact->id, 'issue_date' => '2026-11-20', 'due_date' => '2026-11-30', 'is_vat_inclusive' => false], [[
        'description' => 'Fictional November tuition', 'quantity' => '1', 'unit_price_centavos' => 2_000_000,
        'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id, 'tax_rate_id' => null,
    ]]);
    $invoice = app(ApproveInvoice::class)->execute($invoice, $actor->id);
    $payment = Payment::factory()->create(['contact_id' => $contact->id, 'payment_date' => '2026-11-21', 'amount_centavos' => 1_000_000, 'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id]);
    app(ApplyPaymentAllocations::class)->execute($payment, [['invoice_id' => $invoice->id, 'amount_centavos' => 1_000_000]]);
    app(PostPayment::class)->execute($payment->refresh(), $actor->id);
    $note = app(CreateCreditNoteDraft::class)->execute($invoice, ['issue_date' => '2026-11-22', 'amount_centavos' => 200_000, 'reason' => 'Fictional tuition adjustment'], $actor->id);
    $note = app(ApproveCreditNote::class)->execute($note, $actor->id, 1);
    Mail::fake();
    $page = visit('/admin/credit-notes/'.$note->id)->withTimezone('Asia/Manila');
    $page->resize(1280, 1000)->assertSee('Void & Reissue')->assertNoJavaScriptErrors()
        ->screenshotElement('main', filename: 'credit-reissue-issued-before')
        ->click('Void & Reissue')->assertSee('Replacement credit details')
        ->assertValue('#credit-amount', '2,000.00')
        ->assertDisabled('button[type="submit"]')
        ->resize(390, 844)->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Cancel')->assertPathIs('/admin/credit-notes/'.$note->id);
    expect($note->fresh()->status)->toBe('approved')->and(CreditNote::query()->count())->toBe(1);
    $page->resize(1280, 1000)->click('Void & Reissue')
        ->fill('#reissue_reason', 'Correct the credit from PHP 2,000 to PHP 2,500.')
        ->fill('#credit-amount', '2500')->fill('#credit-reason', 'Corrected fictional tuition adjustment')
        ->screenshotElement('main', filename: 'credit-reissue-review')
        ->screenshotElement('form [data-slot="card"]:nth-child(1)', filename: 'credit-reissue-reason')
        ->screenshotElement('form [data-slot="card"]:nth-child(3)', filename: 'credit-reissue-details')
        ->click('Void & create replacement')->assertSee('Replacement credit note')
        ->assertSee('Review this draft and approve it before issuing or emailing it.')
        ->assertNotPresent('button:text-is("Send by email")')->assertNoJavaScriptErrors()
        ->screenshotElement('[role="alert"]:has-text("Replacement credit note")', filename: 'credit-reissue-draft-link')
        ->screenshotElement('main', filename: 'credit-reissue-draft');
    $replacement = CreditNote::query()->where('replaces_credit_note_id', $note->id)->sole();
    expect($replacement->status)->toBe('draft')->and($replacement->total_centavos)->toBe(250_000)
        ->and($note->fresh()->status)->toBe('voided')->and($invoice->fresh()->amount_credited_centavos)->toBe(0)
        ->and($invoice->fresh()->amount_paid_centavos)->toBe(1_000_000);
    $page->click('a[href="/admin/credit-notes/'.$note->id.'"]')
        ->assertSee('This credit note has been replaced')
        ->screenshotElement('[role="alert"]:has-text("This credit note has been replaced")', filename: 'credit-reissue-original-link')
        ->screenshotElement('main', filename: 'credit-reissue-original-voided')
        ->click('a[href="/admin/credit-notes/'.$replacement->id.'"]')
        ->click('Approve & Issue')->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Issued')->assertSee('Send by email')->assertNoJavaScriptErrors()
        ->assertNotPresent('[role="dialog"]')
        ->screenshotElement('[data-slot="card"]:has-text("Original invoice")', filename: 'credit-reissue-issued-summary')
        ->screenshotElement('main', filename: 'credit-reissue-replacement-issued');
    expect($replacement->fresh()->status)->toBe('approved')
        ->and($invoice->fresh()->balanceDue()->centavos())->toBe(750_000)
        ->and($invoice->fresh()->amount_paid_centavos)->toBe(1_000_000);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});
