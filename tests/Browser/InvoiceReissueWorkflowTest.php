<?php

declare(strict_types=1);

use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateInvoiceDraft;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    useLmsSqliteMirror();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-29 09:00:00', 'Asia/Manila'));
    School::current()->forceFill(['base_currency' => 'AED', 'currency_display' => 'code'])->save();
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create([
        'code' => '2026-11',
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-30',
    ]);
    $this->actor = User::factory()->withoutLmsMirror()->create();
    $this->actor->syncRoles(['accountant']);
    $this->actingAs($this->actor);
    $this->customer = Contact::factory()->customer()->create([
        'name' => 'Demo Tuition Customer',
        'email' => 'tuition@example.test',
    ]);
    $draft = app(CreateInvoiceDraft::class)->execute([
        'type' => Invoice::TYPE_SALES,
        'contact_id' => $this->customer->id,
        'issue_date' => '2026-11-20',
        'due_date' => '2026-11-27',
        'reference' => 'AED-REISSUE-REVIEW',
        'is_vat_inclusive' => false,
        'terms' => 'Pay within seven days.',
        'notes' => 'Original internal note.',
    ], [[
        'description' => 'November tuition',
        'quantity' => '1',
        'unit_price_centavos' => 100_000,
        'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id,
        'tax_rate_id' => null,
    ]]);
    $this->original = app(ApproveInvoice::class)->execute($draft, $this->actor->id);
});

it('reviews copied invoice details and issues a linked replacement only after an explicit save', function (): void {
    $original = $this->original;
    $originalNumber = $original->number;
    $originalUrl = '/admin/invoices/'.$original->id;
    $page = visit($originalUrl);

    $page->resize(1440, 1000)
        ->assertSee($originalNumber)
        ->click('Void & Reissue')
        ->assertPathIs($originalUrl.'/reissue')
        ->assertSee('Replacement invoice details')
        ->assertSee('Demo Tuition Customer')
        ->assertValue('#reference', 'AED-REISSUE-REVIEW')
        ->assertValue('[aria-label="Line 1 description"]', 'November tuition')
        ->assertValue('[aria-label="Line 1 unit price"]', '1,000.00')
        ->assertValue('#terms', 'Pay within seven days.')
        ->assertValue('#notes', 'Original internal note.')
        ->assertDisabled('button[type="submit"]')
        ->assertScript('document.querySelector("#reissue_reason").required')
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: 'invoice-reissue-review-mobile')
        ->click('Cancel')
        ->assertPathIs($originalUrl)
        ->assertNoJavaScriptErrors();

    expect($original->fresh()->status)->toBe(Invoice::STATUS_APPROVED)
        ->and(Invoice::query()->count())->toBe(1);

    $page->resize(1440, 1000)
        ->click('Void & Reissue')
        ->fill('#reissue_reason', 'Correct the tuition charge to AED 900.')
        ->fill('[aria-label="Line 1 unit price"]', '900')
        ->assertEnabled('button[type="submit"]')
        ->click('Void & create replacement')
        ->assertSee('Replacement invoice')
        ->assertSee('Review this draft and approve it before sending it to the customer.')
        ->assertSee('Correct the tuition charge to AED 900.')
        ->assertNotPresent('button:text-is("Send by email")')
        ->assertNoJavaScriptErrors();

    $replacement = Invoice::query()->where('replaces_invoice_id', $original->id)->firstOrFail();
    expect($replacement->number)->not->toBe($originalNumber)
        ->and($replacement->status)->toBe(Invoice::STATUS_DRAFT)
        ->and($replacement->currency)->toBe('AED')
        ->and($replacement->total_centavos)->toBe(90_000)
        ->and($replacement->journal_entry_id)->toBeNull()
        ->and($replacement->sent_at)->toBeNull()
        ->and($original->fresh()->status)->toBe(Invoice::STATUS_VOIDED)
        ->and($original->fresh()->total_centavos)->toBe(100_000)
        ->and(Invoice::query()->count())->toBe(2);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();

    $page->assertPathIs('/admin/invoices/'.$replacement->id)
        ->screenshot(filename: 'invoice-reissue-replacement-draft')
        ->click('a[href="'.$originalUrl.'"]')
        ->assertPathIs($originalUrl)
        ->assertSee('This invoice has been replaced')
        ->assertSee($replacement->number)
        ->click('a[href="/admin/invoices/'.$replacement->id.'"]')
        ->assertPathIs('/admin/invoices/'.$replacement->id)
        ->click('Approve')
        ->click('Approve and post')
        ->assertSee('Send by email')
        ->assertNoJavaScriptErrors();

    expect($replacement->fresh()->status)->toBe(Invoice::STATUS_APPROVED)
        ->and($replacement->fresh()->sent_at)->toBeNull()
        ->and($replacement->fresh()->journal_entry_id)->not->toBeNull();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});
