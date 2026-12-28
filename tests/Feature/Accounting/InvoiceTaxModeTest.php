<?php

declare(strict_types=1);

use App\Actions\Accounting\ApproveCreditNote;
use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Actions\Accounting\CreateInvoiceDraft;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\RecurringInvoice;
use App\Models\Pas\School;
use App\Models\Pas\TaxRate;
use App\Models\User;
use App\Services\Accounting\InvoicePdf;
use App\Services\Documents\DocumentArchiveStore;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\DB;

/*
 * One price, three meanings: tax on top, tax inside, or outside VAT.
 * Followed from the draft through the printed document to the ledger, because
 * the three have to agree to the centavo.
 */

beforeEach(function (): void {
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'TAX-2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
    $this->actor = User::factory()->create();
    $this->actor->syncRoles(['accountant']);
    $this->rate = TaxRate::factory()->vatSales()->create(['code' => 'VAT_5', 'name' => 'VAT 5%', 'rate_bps' => 500]);
    $this->income = ChartOfAccount::query()->where('code', '4100')->firstOrFail();
});

function taxModeInvoice(string $mode): Invoice
{
    $draft = app(CreateInvoiceDraft::class)->execute([
        'type' => Invoice::TYPE_SALES, 'contact_id' => Contact::factory()->create()->id,
        'issue_date' => '2026-08-01', 'due_date' => '2026-08-31', 'tax_mode' => $mode,
    ], [[
        'description' => 'Term fee', 'quantity' => '1', 'unit_price_centavos' => 89_950,
        'account_id' => test()->income->id, 'tax_rate_id' => test()->rate->id,
    ]]);

    return app(ApproveInvoice::class)->execute($draft, (int) test()->actor->id)->refresh();
}

function taxModeHtml(Invoice $invoice): string
{
    app(InvoicePdf::class)->bytes($invoice);

    return app(DocumentArchiveStore::class)->find($invoice)->html;
}

it('posts and prints the same figures in every mode', function (string $mode, int $net, int $vat, int $total, array $printed): void {
    $invoice = taxModeInvoice($mode);
    $entry = $invoice->journalEntry->load('lines');

    expect([$invoice->total_centavos - $invoice->vat_centavos, $invoice->vat_centavos, $invoice->total_centavos])->toBe([$net, $vat, $total])
        ->and($entry->lines->sum('debit_centavos'))->toBe($total)
        ->and($entry->lines->firstWhere('account_id', $this->income->id)->credit_centavos)->toBe($net)
        ->and($entry->lines)->toHaveCount($vat === 0 ? 2 : 3)
        ->and(taxModeHtml($invoice))->toContain('Subtotal', ...$printed);
})->with([
    'exclusive' => ['exclusive', 89_950, 4_498, 94_448, ['VAT 5%', '899.50', '44.98', '944.48']],
    'inclusive' => ['inclusive', 85_667, 4_283, 89_950, ['VAT 5%', '856.67', '42.83', '899.50']],
    'none' => ['none', 89_950, 0, 89_950, ['899.50']],
]);

it('prints a tax-inclusive unit price before tax, so the line reads across', function (): void {
    $html = taxModeHtml(taxModeInvoice('inclusive'));

    preg_match('/<td class="c-price">([^<]+)</', $html, $price);
    preg_match('/<td class="c-amount">([^<]+)</', $html, $amount);

    expect($price[1])->toContain('856.67')->toBe($amount[1]);
});

it('never calls a document outside VAT exempt, taxed or a tax invoice', function (): void {
    School::current()->update(['invoice_title' => 'tax_invoice', 'tax_id_label' => 'TRN', 'tin' => '100-200-300']);

    $outside = taxModeInvoice('none');
    expect(taxModeHtml($outside))->not->toContain('VAT-exempt sales', 'VAT 5%', 'Tax invoice', '<th class="c-vat">')
        ->and($outside->lines->first()->tax_rate_id)->toBeNull();

    expect(taxModeHtml(taxModeInvoice('exclusive')))->toContain('Tax invoice', 'TRN <span class="mono">100-200-300');
});

it('offers a payment advice only while a sales invoice has money owing', function (): void {
    $invoice = taxModeInvoice('inclusive');
    $render = fn (): string => view('invoices.pdf', ['invoice' => $invoice, 'seller' => School::current(), 'logo' => null])->render();

    expect($render())->toContain('Payment advice', 'Amount enclosed');

    $invoice->amount_paid_centavos = $invoice->total_centavos;
    expect($render())->not->toContain('Payment advice</p>');

    $invoice->amount_paid_centavos = 0;
    $invoice->type = Invoice::TYPE_PURCHASE;
    expect($render())->not->toContain('Payment advice</p>');
});

it('credits an invoice outside VAT without inventing tax', function (): void {
    $source = taxModeInvoice('none');
    $draft = app(CreateCreditNoteDraft::class)->execute($source, [
        'issue_date' => '2026-08-15', 'amount_centavos' => 30_000, 'reason' => 'Overcharged', 'source_invoice_line_ids' => [],
    ], (int) $this->actor->id);
    $note = app(ApproveCreditNote::class)->execute($draft, (int) $this->actor->id, $draft->revision);

    expect($note->lines->sum('net_centavos'))->toBe(30_000)
        ->and($note->lines->sum('tax_centavos'))->toBe(0)
        ->and($source->refresh()->balanceDue()->centavos())->toBe(59_950);
});

it('requires one of the three modes on the form', function (mixed $mode): void {
    $this->actingAs($this->actor)->post(route('admin.invoices.store'), ['type' => 'sales', 'tax_mode' => $mode])
        ->assertSessionHasErrors('tax_mode');
})->with([null, 'exempt', true]);

it('carries every old choice into the new column and back', function (): void {
    /** @var object{up: callable, down: callable} $migration */
    $migration = require database_path('migrations/2026_12_28_062713_add_tax_mode_to_pas_invoices_and_pas_recurring_invoices.php');
    $inclusive = Invoice::factory()->create(['tax_mode' => 'inclusive']);
    $exclusive = Invoice::factory()->create(['tax_mode' => 'exclusive']);
    $schedule = RecurringInvoice::factory()->create(['tax_mode' => 'inclusive']);

    $migration->down();
    expect((bool) DB::table('pas_invoices')->where('id', $inclusive->id)->value('is_vat_inclusive'))->toBeTrue()
        ->and((bool) DB::table('pas_invoices')->where('id', $exclusive->id)->value('is_vat_inclusive'))->toBeFalse();

    DB::table('pas_invoices')->where('id', $exclusive->id)->update(['is_opening_item' => true]);
    $migration->up();
    expect(DB::table('pas_invoices')->where('id', $inclusive->id)->value('tax_mode'))->toBe('inclusive')
        ->and(DB::table('pas_invoices')->where('id', $exclusive->id)->value('tax_mode'))->toBe('none')
        ->and(DB::table('pas_recurring_invoices')->where('id', $schedule->id)->value('tax_mode'))->toBe('inclusive');
});
