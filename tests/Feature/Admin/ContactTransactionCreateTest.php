<?php

declare(strict_types=1);

use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Models\User;
use Database\Seeders\AccountingCatalogSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(AccountingCatalogSeeder::class);
    $this->actor = User::factory()->create();
    $this->actor->assignRole('accountant');
    $this->actingAs($this->actor);
});

it('preselects a valid contact on a new transaction', function (string $resource, string $type, bool $customer): void {
    $contact = Contact::factory()->create(['is_customer' => $customer, 'is_supplier' => ! $customer]);

    $this->get(route("admin.{$resource}.create", ['type' => $type, 'contact_id' => $contact->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('initialContactId', $contact->id)->where('type', $type));
})->with([
    ['invoices', 'sales', true], ['invoices', 'purchase', false],
    ['payments', 'receipt', true], ['payments', 'disbursement', false],
]);

it('refuses inactive wrong-role and foreign contacts before loading a transaction form', function (string $resource, string $type): void {
    $foreignSchool = School::factory()->create();
    foreach ([
        ['is_active' => false],
        ['is_customer' => false, 'is_supplier' => true],
        ['school_id' => $foreignSchool->id],
    ] as $attributes) {
        $contact = Contact::factory()->create($attributes);
        $this->get(route("admin.{$resource}.create", ['type' => $type, 'contact_id' => $contact->id]))
            ->assertSessionHasErrors('contact_id');
    }
})->with([['invoices', 'sales'], ['payments', 'receipt']]);

it('loads only the selected customers outstanding invoices on receipt creation', function (): void {
    $contact = Contact::factory()->create();
    $invoice = Invoice::factory()->create([
        'contact_id' => $contact->id, 'status' => 'approved', 'total_centavos' => 10000,
    ]);
    Invoice::factory()->create(['status' => 'approved', 'total_centavos' => 99900]);

    $this->get(route('admin.payments.create', ['contact_id' => $contact->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('initialContactId', $contact->id)
        ->has('outstandingInvoices', 1)->where('outstandingInvoices.0.id', $invoice->id));
});

it('keeps transaction create forms unselected when no contact is requested', function (string $resource): void {
    $this->get(route("admin.{$resource}.create"))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('initialContactId', null));
})->with(['invoices', 'payments']);

it('refuses a read-only user even with a valid preselected contact', function (string $resource): void {
    $this->actor->syncRoles(['auditor']);
    $contact = Contact::factory()->create();
    $this->get(route("admin.{$resource}.create", ['contact_id' => $contact->id]))->assertForbidden();
})->with(['invoices', 'payments']);
