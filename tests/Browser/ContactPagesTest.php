<?php

declare(strict_types=1);

use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\User;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    useLmsSqliteMirror();
    Mail::fake();
    $this->seed(AccountingCatalogSeeder::class);
    $actor = User::factory()->withoutLmsMirror()->create();
    $actor->syncRoles(['accountant']);
    $this->actingAs($actor);
});

it('reviews an invoice recipient on a narrow contact page without sending', function (): void {
    $contact = Contact::factory()->create([
        'name' => 'Santos Family — November Tuition Account',
        'is_customer' => true,
        'is_supplier' => false,
        'email' => 'family@example.test',
    ]);
    $invoice = Invoice::factory()->approved(120000, 0)->create([
        'contact_id' => $contact->id,
        'number' => 'INV-REVIEW-001',
    ]);

    $page = visit('/admin/contacts/'.$contact->id)->on()->mobile();
    $page->resize(360, 800)
        ->assertSee($contact->name)
        ->assertSee('INV-REVIEW-001')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: 'contact-mobile')
        ->click('Send invoice')
        ->assertSee('Review the recipient before emailing the invoice PDF and payment link.')
        ->assertValue('input[type="email"]', 'family@example.test')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Cancel')
        ->assertNoJavaScriptErrors();

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    expect($invoice->fresh()->sent_at)->toBeNull();
});

it('opens a supplier statement from its contact and fits the report on mobile', function (): void {
    $contact = Contact::factory()->supplier()->create(['name' => 'Campus Supplies']);
    $page = visit('/admin/contacts');

    $page->click('Campus Supplies')
        ->assertPathIs('/admin/contacts/'.$contact->id)
        ->assertSee('Supplier payments')
        ->screenshot(filename: 'contact-desktop')
        ->click('View statement')
        ->assertPathIs('/admin/reports/contact-statements')
        ->assertQueryStringHas('contact_id', (string) $contact->id)
        ->assertQueryStringHas('type', 'supplier')
        ->assertSee('Save statement')
        ->screenshot(filename: 'statement-desktop')
        ->resize(360, 800)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: 'statement-mobile')
        ->click('Back to contact')
        ->assertPathIs('/admin/contacts/'.$contact->id)
        ->assertNoJavaScriptErrors();
});

it('keeps the contact activity width stable when a status filter has no matching invoices', function (): void {
    $contact = Contact::factory()->create(['name' => 'Santos Family', 'is_customer' => true, 'is_supplier' => false]);
    Invoice::factory()->approved(120000, 0)->create([
        'contact_id' => $contact->id, 'number' => 'INV-WIDTH-001',
    ]);

    $url = '/admin/contacts/'.$contact->id.'?category=invoices&email=pending&status=';
    $page = visit($url.'approved');
    $page->resize(1600, 1000)->assertSee('INV-WIDTH-001');
    $width = $page->script('() => document.querySelector("[role=tabpanel]").getBoundingClientRect().width');

    $page->navigate($url.'paid')
        ->assertQueryStringHas('status', 'paid')
        ->assertSee('No invoices waiting to be emailed')
        ->assertScript('document.querySelector("[role=tabpanel]").getBoundingClientRect().width', $width)
        ->navigate($url.'approved')
        ->assertSee('INV-WIDTH-001')
        ->assertScript('document.querySelector("[role=tabpanel]").getBoundingClientRect().width', $width)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
