<?php

declare(strict_types=1);

use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    useLmsSqliteMirror();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00:00', 'Asia/Manila'));
    School::current()->forceFill(['base_currency' => 'AED', 'currency_display' => 'code'])->save();
    $actor = User::factory()->withoutLmsMirror()->create();
    $actor->syncRoles(['payroll-officer']);
    $this->actingAs($actor);

    $supplier = Contact::factory()->supplier()->create(['name' => 'Demo Stationery Supplier']);
    foreach ([['BILL-DEMO-1', null, null], ['BILL-DEMO-2', '2026-11-18', 'Waiting for the delivery note'], ['BILL-DEMO-3', '2026-11-25', null]] as [$number, $date, $note]) {
        Invoice::factory()->purchase()->approved()->create([
            'contact_id' => $supplier->id,
            'number' => $number,
            'issue_date' => '2026-11-10',
            'due_date' => '2026-11-30',
            'expected_payment_date' => $date,
            'expected_payment_note' => $note,
        ]);
    }
});

it('changes a planned date from the bill list and finds it with the filter', function (): void {
    $page = visit('/admin/invoices?type=purchase');
    // travelTo() moves the server's clock only; the calendar opens on the
    // browser's.
    $page->script(<<<'JS'
        (() => {
            Date = class extends Date {
                constructor(...args) { super(...(args.length ? args : ['2026-11-20T01:00:00Z'])); }
                static now() { return new Date('2026-11-20T01:00:00Z').getTime(); }
            };
        })()
        JS);

    $page->resize(1440, 900)
        ->assertSee('Date passed')
        ->assertSee('Set date')
        ->click('[aria-label^="Planned date for BILL-DEMO-3"]')
        ->assertSee('The due date stays 2026-11-30.')
        ->click('[role="dialog"] button:has-text("Nov 25, 2026")')
        ->click('button[data-day="11/24/2026"]')
        ->keys('[data-slot="popover-content"]', 'Escape')
        ->fill('[role="dialog"] input', 'Pay with the Tuesday run')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Planned date saved for BILL-DEMO-3.')
        ->assertSee('Pay with the Tuesday run');

    $bill = Invoice::query()->where('number', 'BILL-DEMO-3')->firstOrFail();
    expect($bill->expected_payment_date?->toDateString())->toBe('2026-11-24')
        ->and($bill->due_date?->toDateString())->toBe('2026-11-30');

    $page->click('[aria-label="Filter by planned date"]')
        ->click('[role="option"]:has-text("Next 7 days")')
        ->assertDontSee('BILL-DEMO-2')
        ->assertDontSee('BILL-DEMO-1')
        ->assertSee('BILL-DEMO-3')
        ->assertNoJavaScriptErrors();

    visit('/admin/invoices/'.$bill->id)
        ->resize(390, 844)
        ->assertSee('Pay with the Tuesday run')
        ->assertNoJavaScriptErrors();
});
