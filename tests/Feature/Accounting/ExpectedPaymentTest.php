<?php

declare(strict_types=1);

use App\Models\Pas\AuditLog;
use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The optional expected date on invoices, planned date on bills.
 *
 * Pinned: only open documents take one, nothing else on the document moves,
 * and it stays with the team rather than reaching the customer.
 */

beforeEach(function (): void {
    // 01:00 on 10 June in Manila, still 9 June in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-06-09 17:00:00', 'UTC'));
});

function expectedPaymentUser(string $role = 'payroll-officer'): User
{
    $user = User::factory()->create();
    $user->syncRoles([$role]);

    return $user;
}

/** @return array<string, ?string> */
function expectedPaymentPayload(?string $date = '2026-06-20', ?string $note = 'Promised by phone'): array
{
    return ['expected_payment_date' => $date, 'expected_payment_note' => $note];
}

it('saves a date and note on an open document and changes nothing else', function (string $type) {
    $invoice = Invoice::factory()->{$type}()->approved()->create();
    $before = $invoice->fresh()->getAttributes();

    $this->actingAs(expectedPaymentUser())
        ->put(route('admin.invoices.expected-payment', $invoice), [
            ...expectedPaymentPayload(),
            'due_date' => '2030-01-01',
            'total_centavos' => 1,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $after = $invoice->fresh()->getAttributes();
    expect($invoice->fresh()->expected_payment_date?->toDateString())->toBe('2026-06-20')
        ->and($after['expected_payment_note'])->toBe('Promised by phone');

    $own = array_flip(['expected_payment_date', 'expected_payment_note', 'updated_at']);
    expect(array_diff_key($after, $own))->toBe(array_diff_key($before, $own));
})->with(['sales', 'purchase']);

it('clears both when sent empty', function () {
    $invoice = Invoice::factory()->approved()->create(expectedPaymentPayload());

    $this->actingAs(expectedPaymentUser())
        ->put(route('admin.invoices.expected-payment', $invoice), expectedPaymentPayload('', ''))
        ->assertSessionHasNoErrors();

    expect($invoice->fresh()->expected_payment_date)->toBeNull()
        ->and($invoice->fresh()->expected_payment_note)->toBeNull();
});

it('records the change in the audit log', function () {
    $invoice = Invoice::factory()->approved()->create();
    $before = AuditLog::query()->count();

    $this->actingAs(expectedPaymentUser())
        ->put(route('admin.invoices.expected-payment', $invoice), expectedPaymentPayload());

    expect(AuditLog::query()->count())->toBe($before + 1);
});

it('refuses a document with nothing left to pay, for a platform admin too', function (string $state) {
    $invoice = $state === 'draft'
        ? Invoice::factory()->withTotals(100_000)->create()
        : Invoice::factory()->{$state}()->create();

    $this->actingAs(expectedPaymentUser())
        ->put(route('admin.invoices.expected-payment', $invoice), expectedPaymentPayload())
        ->assertForbidden();

    $admin = User::factory()->withoutLmsMirror()->create();
    $admin->syncRoles(['platform-admin']);
    $admin = $admin->fresh();

    $this->actingAs($admin)
        ->put(route('admin.invoices.expected-payment', $invoice), expectedPaymentPayload())
        ->assertSessionHasErrors('expected_payment_date');

    expect($invoice->fresh()->expected_payment_date)->toBeNull();
})->with(['draft', 'paid', 'voided']);

it('refuses a read-only user and hides the control from them', function () {
    $invoice = Invoice::factory()->approved()->create();
    $auditor = expectedPaymentUser('auditor');

    $this->actingAs($auditor)
        ->put(route('admin.invoices.expected-payment', $invoice), expectedPaymentPayload())
        ->assertForbidden();

    $this->actingAs($auditor)->get(route('admin.invoices.index'))
        ->assertInertia(fn (Assert $page) => $page->where('invoices.data.0.can.set_expected_payment', false));
});

it('cannot reach another school\'s document', function () {
    $home = School::current();
    $other = School::factory()->create();
    $other->makeCurrent();
    $foreign = Invoice::factory()->approved()->create(['contact_id' => Contact::factory()->create()->id]);
    $home->makeCurrent();

    $this->actingAs(expectedPaymentUser())
        ->put(route('admin.invoices.expected-payment', $foreign->id), expectedPaymentPayload())
        ->assertNotFound();
});

it('rejects an unreadable date and an overlong note', function () {
    $invoice = Invoice::factory()->approved()->create();

    $this->actingAs(expectedPaymentUser())
        ->put(route('admin.invoices.expected-payment', $invoice), expectedPaymentPayload('20/06/2026', str_repeat('x', 501)))
        ->assertSessionHasErrors(['expected_payment_date', 'expected_payment_note']);
});

it('filters open documents by their date', function (string $filter, array $numbers) {
    foreach ([
        'PASSED' => '2026-06-09',
        'TODAY' => '2026-06-10',
        'LAST-DAY' => '2026-06-16',
        'LATER' => '2026-06-17',
        'NONE' => null,
    ] as $number => $date) {
        Invoice::factory()->approved()->create(['number' => $number, 'expected_payment_date' => $date]);
    }
    // Settled, so no filter should return it.
    Invoice::factory()->paid()->create(['number' => 'SETTLED', 'expected_payment_date' => '2026-06-09']);

    $this->actingAs(expectedPaymentUser())
        ->get(route('admin.invoices.index', ['expected' => $filter, 'sort' => 'expected']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.expected', $filter)
            ->where('invoices.data', fn ($rows) => collect($rows)->pluck('number')->all() === $numbers));
})->with([
    'passed' => ['passed', ['PASSED']],
    'next 7 days' => ['next_7_days', ['TODAY', 'LAST-DAY']],
    'with a date' => ['set', ['PASSED', 'TODAY', 'LAST-DAY', 'LATER']],
    'without a date' => ['unset', ['NONE']],
]);

it('sorts soonest first with undated documents last, and marks only passed ones', function () {
    Invoice::factory()->approved()->create(['number' => 'NONE']);
    Invoice::factory()->approved()->create(['number' => 'TODAY', 'expected_payment_date' => '2026-06-10']);
    Invoice::factory()->approved()->create(['number' => 'PASSED', 'expected_payment_date' => '2026-06-09']);
    Invoice::factory()->paid()->create(['number' => 'SETTLED', 'expected_payment_date' => '2026-06-01']);

    $this->actingAs(expectedPaymentUser())
        ->get(route('admin.invoices.index', ['sort' => 'expected']))
        ->assertInertia(fn (Assert $page) => $page->where('invoices.data', fn ($rows) => collect($rows)
            ->pluck('expected_payment_passed', 'number')->all() === [
                'SETTLED' => false, 'PASSED' => true, 'TODAY' => false, 'NONE' => false,
            ]));
});

it('ignores an unknown filter or sort', function () {
    Invoice::factory()->approved()->create();

    $this->actingAs(expectedPaymentUser())
        ->get(route('admin.invoices.index', ['expected' => 'nonsense', 'sort' => 'total_centavos;']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.expected', null)->where('filters.sort', null)->has('invoices.data', 1));
});

it('keeps the note off the printed invoice and the public pay page', function () {
    $invoice = Invoice::factory()->approved()->create([
        ...expectedPaymentPayload(note: 'Slow payer, chase weekly'),
        'pay_token' => str_repeat('a', 64),
    ]);

    $print = $this->actingAs(expectedPaymentUser())->get(route('admin.invoices.print', $invoice));
    expect($print->getContent())->not->toContain('Slow payer');

    auth()->logout();
    $this->get(route('public.pay.show', ['slug' => School::current()->slug, 'token' => $invoice->pay_token]))
        ->assertOk()->assertDontSee('Slow payer')->assertDontSee('expected_payment');
});
