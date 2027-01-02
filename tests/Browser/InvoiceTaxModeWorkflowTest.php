<?php

declare(strict_types=1);

use App\Actions\Accounting\CreateInvoiceDraft;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Models\Pas\TaxRate;
use App\Models\User;
use Database\Seeders\AccountingCatalogSeeder;

beforeEach(function (): void {
    useLmsSqliteMirror();
    School::current()->forceFill(['base_currency' => 'AED', 'currency_display' => 'code'])->save();
    $this->seed(AccountingCatalogSeeder::class);
    $this->actor = User::factory()->withoutLmsMirror()->create();
    $this->actor->syncRoles(['super-admin']);
    $this->actingAs($this->actor);
});

it('switches a draft from tax inclusive to no tax and saves the choice', function (): void {
    $draft = app(CreateInvoiceDraft::class)->execute([
        'type' => Invoice::TYPE_SALES,
        'contact_id' => Contact::factory()->customer()->create()->id,
        'issue_date' => '2026-08-01',
        'tax_mode' => Invoice::TAX_MODE_INCLUSIVE,
    ], [[
        'description' => 'Term fee',
        'quantity' => '1',
        'unit_price_centavos' => 89_950,
        'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id,
        'tax_rate_id' => TaxRate::factory()->vatSales()->create(['code' => 'VAT_5', 'name' => 'VAT 5%', 'rate_bps' => 500])->id,
    ]]);

    visit("/admin/invoices/{$draft->id}/edit")
        ->resize(1440, 1000)
        ->assertSee('Tax inclusive')
        ->assertSeeIn('[aria-label="Line 1 tax amount"]', '42.83')
        ->assertSee('856.67')
        ->click('#tax_mode')
        ->click('[role="option"]:has-text("No tax")')
        ->assertSee('Outside VAT')
        ->assertDontSee('VAT-exempt sales')
        ->assertDisabled('[aria-label="Line 1 VAT treatment"]')
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: 'invoice-tax-mode-mobile')
        ->click('Save draft')
        ->assertPathIs("/admin/invoices/{$draft->id}")
        ->assertSee('This document is outside VAT.');

    expect($draft->refresh()->only(['tax_mode', 'vat_centavos', 'total_centavos']))
        ->toBe(['tax_mode' => 'none', 'vat_centavos' => 0, 'total_centavos' => 89_950]);
});

// Saving is covered by OrganisationControllerTest: this page posts multipart
// with a spoofed method, which the in-process browser server does not decode.
it('offers the invoice title and renames the tax number field to match its label', function (): void {
    visit('/admin/organization')
        ->resize(1440, 1000)
        ->assertSeeIn('label[for="tin"]', 'TIN')
        ->click('#invoice_title')
        ->click('[role="option"]:has-text("Tax invoice")')
        ->assertSeeIn('#invoice_title', 'Tax invoice')
        ->click('#tax_id_label')
        ->click('[role="option"]:has-text("TRN")')
        ->assertSeeIn('label[for="tin"]', 'TRN');
});
