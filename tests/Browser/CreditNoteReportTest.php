<?php

declare(strict_types=1);

use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\Invoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;

beforeEach(function (): void {
    useLmsSqliteMirror();
    $this->seed(AccountingCatalogSeeder::class);
    $actor = User::factory()->withoutLmsMirror()->create();
    $actor->syncRoles(['accountant']);
    $this->actingAs($actor);

    foreach ([['Demo Customer One', 'CN-DEMO-1', 'approved', '2026-08-15'], ['Demo Customer Two', 'CN-DEMO-2', 'voided', '2026-09-10']] as [$name, $number, $state, $date]) {
        $invoice = Invoice::factory()->create(['contact_id' => Contact::factory()->create(['name' => $name])->id, 'number' => str_replace('CN', 'INV', $number)]);
        $note = CreditNote::factory()->forInvoice($invoice)->{$state}()->create([
            'number' => $number, 'issue_date' => CarbonImmutable::parse($date), 'reason' => 'Fictional correction of a charge that was entered twice',
            'net_centavos' => 100_000, 'tax_centavos' => 12_000, 'total_centavos' => 112_000,
        ]);
        if ($state === 'approved') {
            CreditNoteAllocation::factory()->forCreditNote($note)->create(['invoice_id' => $invoice->id, 'amount_centavos' => 40_000]);
        }
    }
});

it('opens from the reports hub, filters by customer and links to the credit note', function (): void {
    visit('/admin/workspaces/accounting/reports')
        ->resize(1440, 1000)
        ->click('a:has-text("Credit note report")')
        ->assertPathIs('/admin/reports/credit-notes')
        ->assertSee('Totals by status')
        ->assertSee('CN-DEMO-1')->assertSee('CN-DEMO-2')
        ->assertSee('720.00')
        // The column the report exists for must not start off-screen.
        ->assertScript('(() => { const c = [...document.querySelectorAll("th")].filter(h => h.textContent.trim() === "Unapplied").pop(); return c.getBoundingClientRect().right <= c.closest("[data-slot=card]").getBoundingClientRect().right; })()')
        ->screenshot(filename: 'credit-note-report-desktop')
        ->click('#customer')
        ->click('[role="option"]:has-text("Demo Customer One")')
        ->assertDontSee('CN-DEMO-2')
        ->assertSee('CN-DEMO-1')
        ->assertQueryStringHas('contact_id')
        ->click('Clear filters')
        ->assertSee('CN-DEMO-2')
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: 'credit-note-report-mobile')
        ->resize(1440, 1000)
        ->click('CN-DEMO-1')
        ->assertPathBeginsWith('/admin/credit-notes/')
        ->assertNoJavaScriptErrors();
});
