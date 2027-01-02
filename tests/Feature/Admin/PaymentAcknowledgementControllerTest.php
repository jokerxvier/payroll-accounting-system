<?php

declare(strict_types=1);

use App\Actions\Accounting\CreatePaymentAcknowledgement;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\VoidPayment;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\PaymentAcknowledgementDelivery;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-29 10:00:00'));
    $this->seed(AccountingCatalogSeeder::class);
    $this->period = AccountingPeriod::factory()->create(['code' => 'PA-2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
    $this->officer = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->officer->syncRoles(['payroll-officer']);
    $this->payment = Payment::factory()->create([
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id,
        'payment_date' => '2026-11-01', 'reference' => 'BANK-ORIGINAL-123', 'amount_centavos' => 100000,
    ]);
    $this->payment = app(PostPayment::class)->execute($this->payment, $this->officer->id);
});

it('adds one acknowledgement to a posted payment without rewriting the payment or ledger', function (): void {
    $original = $this->payment->getRawOriginal();
    $journalCount = JournalEntry::query()->count();
    $url = route('admin.payments.acknowledgement.store', $this->payment);
    $this->actingAs($this->officer)->from(route('admin.payments.show', $this->payment))->post($url)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url)->assertSessionHasNoErrors();
    $acknowledgement = PaymentAcknowledgement::query()->sole();
    expect($acknowledgement->number)->toBe('PA-2026-00001')
        ->and($this->payment->refresh()->getRawOriginal())->toEqual($original)
        ->and(JournalEntry::query()->count())->toBe($journalCount)
        ->and(DocumentArchive::query()->where('document_type', 'payment_ack')->count())->toBe(1);
    $this->get(route('admin.payments.show', $this->payment))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('payment.acknowledgement.number', 'PA-2026-00001')
        ->where('payment.acknowledgement.amount_centavos', 100000)
        ->where('payment.acknowledgement.unallocated_centavos', 100000)
        ->where('payment.acknowledgement.payment_date', '2026-11-01')
        ->where('payment.acknowledgement.issue_date', '2026-11-29')
        ->where('payment.can.create_acknowledgement', false));
    $this->get(route('admin.payments.acknowledgement.pdf', $this->payment))->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('uses existing staff permissions and gives auditors download access only', function (string $role, bool $canCreate, bool $canRead): void {
    $user = User::factory()->withoutLmsMirror()->create()->refresh();
    $user->syncRoles([$role]);
    $this->actingAs($user);
    $response = $this->post(route('admin.payments.acknowledgement.store', $this->payment));
    if ($canCreate) {
        $response->assertSessionHasNoErrors();
    } else {
        $response->assertForbidden();
        app(CreatePaymentAcknowledgement::class)->execute($this->payment, $this->officer->id);
    }
    $download = $this->get(route('admin.payments.acknowledgement.pdf', $this->payment));
    $canRead ? $download->assertOk() : $download->assertForbidden();
    if (! $canCreate) {
        $this->post(route('admin.payments.acknowledgement.send', $this->payment), ['email' => 'payer@example.test', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
    }
})->with([
    ['super-admin', true, true], ['accountant', true, true], ['payroll-officer', true, true],
    ['auditor', false, true], ['hr', false, false], ['platform-admin', true, true],
]);

it('does not create acknowledgements for drafts, voided payments or supplier disbursements', function (string $state): void {
    $payment = Payment::factory()->create(['type' => $state === 'disbursement' ? 'disbursement' : 'receipt', 'status' => $state === 'disbursement' ? 'posted' : $state]);
    $this->actingAs($this->officer)->from(route('admin.payments.show', $payment))
        ->post(route('admin.payments.acknowledgement.store', $payment))
        ->assertRedirect(route('admin.payments.show', $payment))->assertSessionHasErrors('acknowledgement');
    expect(PaymentAcknowledgement::query()->count())->toBe(0);
})->with(['draft', 'voided', 'disbursement']);

it('keeps platform administrators subject to source-state validation', function (): void {
    $admin = User::factory()->withoutLmsMirror()->create()->refresh();
    $admin->syncRoles(['platform-admin']);
    $draft = Payment::factory()->create(['cash_account_id' => $this->payment->cash_account_id]);
    $this->actingAs($admin)->post(route('admin.payments.acknowledgement.store', $draft))->assertSessionHasErrors('acknowledgement');
    expect(PaymentAcknowledgement::query()->count())->toBe(0);
});

it('hides all acknowledgement routes for a payment from another school', function (): void {
    $other = School::factory()->create();
    $foreign = $other->execute(fn () => Payment::factory()->create());
    $this->actingAs($this->officer)->post(route('admin.payments.acknowledgement.store', $foreign))->assertNotFound();
    $this->get(route('admin.payments.acknowledgement.pdf', $foreign))->assertNotFound();
    $this->post(route('admin.payments.acknowledgement.send', $foreign), ['email' => 'payer@example.test', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
});

it('allows first acknowledgement of a historical posted payment in a closed period', function (): void {
    $this->period->update(['status' => 'closed']);
    $this->actingAs($this->officer)->post(route('admin.payments.acknowledgement.store', $this->payment))->assertSessionHasNoErrors();
    expect($this->period->fresh()->status)->toBe('closed')->and($this->payment->fresh()->status)->toBe('posted');
});

it('validates recipient and intent, tracks delivery and deduplicates the same email request', function (): void {
    Queue::fake();
    app(CreatePaymentAcknowledgement::class)->execute($this->payment, $this->officer->id);
    $this->actingAs($this->officer)->post(route('admin.payments.acknowledgement.send', $this->payment), ['email' => 'invalid'])->assertSessionHasErrors(['email', 'idempotency_key']);
    $request = ['email' => 'override@example.test', 'idempotency_key' => (string) Str::uuid()];
    $this->post(route('admin.payments.acknowledgement.send', $this->payment), $request)->assertSessionHasNoErrors();
    $this->post(route('admin.payments.acknowledgement.send', $this->payment), $request)->assertSessionHasNoErrors();
    expect(PaymentAcknowledgementDelivery::query()->count())->toBe(1);
    $this->get(route('admin.payments.show', $this->payment))->assertInertia(fn (Assert $page) => $page->where('payment.acknowledgement.latest_delivery.recipient', 'override@example.test'));
    $this->post(route('admin.payments.acknowledgement.send', $this->payment), [...$request, 'email' => 'different@example.test'])->assertSessionHasErrors('acknowledgement');
});

it('preserves an acknowledgement after voiding while stopping queued and future emails', function (): void {
    Queue::fake();
    $acknowledgement = app(CreatePaymentAcknowledgement::class)->execute($this->payment, $this->officer->id);
    $this->actingAs($this->officer)->post(route('admin.payments.acknowledgement.send', $this->payment), ['email' => 'payer@example.test', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $original = $acknowledgement->getRawOriginal();
    app(VoidPayment::class)->execute($this->payment, $this->officer->id, 'Demo cancellation', CarbonImmutable::parse('2026-11-29'));
    expect($acknowledgement->refresh()->getRawOriginal())->toEqual($original)
        ->and(PaymentAcknowledgementDelivery::query()->sole()->status)->toBe('cancelled');
    $this->get(route('admin.payments.show', $this->payment))->assertInertia(fn (Assert $page) => $page->where('payment.acknowledgement.is_voided', true)->where('payment.acknowledgement.can.send', false));
    $this->get(route('admin.payments.acknowledgement.pdf', $this->payment))->assertOk();
    $this->from(route('admin.payments.show', $this->payment))
        ->post(route('admin.payments.acknowledgement.send', $this->payment), ['email' => 'payer@example.test', 'idempotency_key' => (string) Str::uuid()])
        ->assertRedirect(route('admin.payments.show', $this->payment))->assertSessionHasErrors('acknowledgement');
});

it('shows missing posting evidence as guidance and refuses document creation', function (): void {
    $legacy = Payment::factory()->posted()->create();
    $this->actingAs($this->officer)->get(route('admin.payments.show', $legacy))->assertInertia(fn (Assert $page) => $page->where('payment.can.create_acknowledgement', false));
    $this->post(route('admin.payments.acknowledgement.store', $legacy))->assertSessionHasErrors('acknowledgement');
    expect(PaymentAcknowledgement::query()->count())->toBe(0);
});

it('exposes configurable acknowledgement numbering without altering payment references', function (): void {
    $admin = User::factory()->withoutLmsMirror()->create()->refresh();
    $admin->syncRoles(['super-admin']);
    $this->actingAs($admin)->get(route('admin.document-numbering.index'))->assertInertia(fn (Assert $page) => $page->where('series.3.type', 'payment_acknowledgement')->where('series.3.prefix', 'PA'));
    $this->patch(route('admin.document-numbering.update'), ['type' => 'payment_acknowledgement', 'prefix' => 'ACK', 'padding' => 4, 'reset_annually' => false, 'next_number' => 7, 'year' => 2026])->assertSessionHasNoErrors();
    $this->post(route('admin.payments.acknowledgement.store', $this->payment))->assertSessionHasNoErrors();
    expect(PaymentAcknowledgement::query()->sole()->number)->toBe('ACK-0007')->and($this->payment->fresh()->reference)->toBe('BANK-ORIGINAL-123');
});

it('opens an issued receipt in the browser for preview and printing', function (): void {
    $this->actingAs($this->officer)->post(route('admin.payments.acknowledgement.store', $this->payment))->assertSessionHasNoErrors();

    $inline = $this->get(route('admin.payments.acknowledgement.pdf', ['payment' => $this->payment, 'inline' => 1]))->assertOk();
    $download = $this->get(route('admin.payments.acknowledgement.pdf', $this->payment))->assertOk();

    expect($inline->headers->get('Content-Disposition'))->toStartWith('inline; filename="payment-receipt-')
        ->and($download->headers->get('Content-Disposition'))->toStartWith('attachment; ')
        ->and($inline->getContent())->toBe($download->getContent());
});

it('previews a draft payment without issuing or numbering anything', function (): void {
    $draft = Payment::factory()->create(['reference' => 'DRAFT-REF', 'amount_centavos' => 25_000]);
    $seen = [];
    View::composer('payment-acknowledgements.pdf', function ($view) use (&$seen): void {
        $seen = $view->getData()['document'];
    });

    $response = $this->actingAs($this->officer)->get(route('admin.payments.acknowledgement.preview', $draft))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $html = view('payment-acknowledgements.pdf', ['document' => $seen, 'logo' => null])->render();

    expect($response->getContent())->toStartWith('%PDF')
        ->and($html)->toContain('class="watermark">DRAFT', 'Draft, not a receipt', 'DRAFT-REF')
        ->not->toContain('This receipt confirms', 'Ledger entry')
        ->and($seen['number'])->toBeNull()
        ->and(PaymentAcknowledgement::query()->count())->toBe(0);
});

it('refuses a receipt preview for posted payments, money paid out and signed-out visitors', function (): void {
    $paidOut = Payment::factory()->create(['type' => Payment::TYPE_DISBURSEMENT]);
    $this->get(route('admin.payments.acknowledgement.preview', $this->payment))->assertRedirect(route('login'));
    $this->actingAs($this->officer)->get(route('admin.payments.acknowledgement.preview', $this->payment))->assertNotFound();
    $this->get(route('admin.payments.acknowledgement.preview', $paidOut))->assertNotFound();

    $employee = User::factory()->withoutLmsMirror()->create();
    $employee->syncRoles(['employee']);
    $draft = Payment::factory()->create();
    $this->actingAs($employee)->get(route('admin.payments.acknowledgement.preview', $draft))->assertForbidden();
});
