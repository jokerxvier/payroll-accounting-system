<?php

declare(strict_types=1);

use App\Actions\Accounting\CreatePaymentAcknowledgement;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\SendPaymentAcknowledgementEmail;
use App\Actions\Accounting\VoidPayment;
use App\Jobs\Accounting\DeliverPaymentAcknowledgementEmail;
use App\Mail\PaymentAcknowledgementIssuedMail;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgementDelivery;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\PaymentAcknowledgementPdf;
use App\Services\Documents\DocumentArchiveStore;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Multitenancy\Models\Tenant;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 10:00:00'));
    $this->dispatcher = Bus::getFacadeRoot();
    Bus::fake();
    Mail::fake();
    $this->school = Tenant::current();
    $this->school->update(['registered_name' => 'Original Organisation', 'email' => 'office@example.test', 'base_currency' => 'AED']);
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'PA-MAIL-2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->payment = Payment::factory()->create([
        'payment_date' => '2026-11-05', 'amount_centavos' => 100_050,
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id,
    ]);
    $this->payment = app(PostPayment::class)->execute($this->payment, $this->actor->id);
    $this->acknowledgement = app(CreatePaymentAcknowledgement::class)->execute($this->payment, $this->actor->id);
    $this->send = app(SendPaymentAcknowledgementEmail::class);
    $this->archives = app(DocumentArchiveStore::class);
});

function acknowledgementEmailJob(PaymentAcknowledgementDelivery $delivery): DeliverPaymentAcknowledgementEmail
{
    return new DeliverPaymentAcknowledgementEmail(test()->school->id, test()->payment->id, test()->acknowledgement->id, $delivery->id);
}

it('creates no automatic send and dispatches a manual request only after the outer commit', function (): void {
    Bus::assertNothingDispatched();
    Mail::assertNothingSent();
    DB::transaction(function (): void {
        $delivery = $this->send->execute($this->acknowledgement, 'override@example.test', $this->actor->id, (string) Str::uuid());
        expect($delivery->status)->toBe('queued')->and($delivery->recipient)->toBe('override@example.test');
        Bus::assertNothingDispatched();
    });
    Bus::assertDispatched(DeliverPaymentAcknowledgementEmail::class, fn ($job): bool => $job->paymentId === $this->payment->id && $job->acknowledgementId === $this->acknowledgement->id);
    Mail::assertNothingSent();
});

it('rolls back a manual request without dispatching it', function (): void {
    expect(fn () => DB::transaction(function (): void {
        $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
        throw new RuntimeException('Rollback request');
    }))->toThrow(RuntimeException::class);
    expect(PaymentAcknowledgementDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
});

it('deduplicates request retries and permits an intentional resend with a new key', function (): void {
    $key = (string) Str::uuid();
    $first = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, $key);
    $same = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, $key);
    $resend = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect($same->id)->toBe($first->id)->and($resend->id)->not->toBe($first->id)
        ->and(PaymentAcknowledgementDelivery::query()->count())->toBe(2);
    Bus::assertDispatchedTimes(DeliverPaymentAcknowledgementEmail::class, 2);
    expect(fn () => $this->send->execute($this->acknowledgement, 'changed@example.test', $this->actor->id, $key))->toThrow(DomainException::class);
});

it('validates recipient and idempotency before persisting a delivery', function (string $recipient, string $key): void {
    expect(fn () => $this->send->execute($this->acknowledgement, $recipient, $this->actor->id, $key))->toThrow(ValidationException::class);
    expect(PaymentAcknowledgementDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
})->with([
    ['not-an-email', 'c1ffae8f-1b86-4bc9-a0d5-337db7369ffd'],
    ["customer@example.test\r\nBcc: another@example.test", 'c1ffae8f-1b86-4bc9-a0d5-337db7369ffd'],
    ['customer@example.test', 'not-a-uuid'],
]);

it('sends the frozen acknowledgement and original appearance exactly once', function (): void {
    $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $bytes = app(PaymentAcknowledgementPdf::class)->bytes($this->acknowledgement);
    $this->school->update(['registered_name' => 'New Organisation', 'email' => 'new@example.test', 'currency_display' => 'hidden']);
    $job = acknowledgementEmailJob($delivery);
    $job->handle($this->archives);
    $job->handle($this->archives);
    expect($delivery->refresh()->status)->toBe('sent')->and($delivery->sent_at)->not->toBeNull();
    Mail::assertSent(PaymentAcknowledgementIssuedMail::class, function (PaymentAcknowledgementIssuedMail $mail) use ($bytes): bool {
        expect($mail->document['school_name'])->toBe('Original Organisation')
            ->and($mail->document)->not->toHaveKeys(['evidence', 'gateway_provider', 'gateway_reference'])
            ->and(base64_decode($mail->pdfBase64, true))->toBe($bytes)
            ->and($mail->render())->toContain('AED 1,000.50', '5 November 2026', '29 November 2026', 'not an official tax receipt')->not->toContain('/pay/', 'Pay now')
            ->and($mail->envelope()->replyTo[0]->address)->toBe('office@example.test');
        $mail->assertHasAttachedData($bytes, $mail->document['filename'], ['mime' => 'application/pdf']);

        return $mail->hasTo('customer@example.test');
    });
    Mail::assertSentCount(1);
});

it('cancels pending and claimed sends on payment void while retaining already sent history', function (): void {
    $sent = $this->send->execute($this->acknowledgement, 'sent@example.test', $this->actor->id, (string) Str::uuid());
    acknowledgementEmailJob($sent)->handle($this->archives);
    $pending = $this->send->execute($this->acknowledgement, 'pending@example.test', $this->actor->id, (string) Str::uuid());
    $claimed = $this->send->execute($this->acknowledgement, 'claimed@example.test', $this->actor->id, (string) Str::uuid());
    $claimed->update(['attempted_at' => now()]);
    app(VoidPayment::class)->execute($this->payment, $this->actor->id, 'Cancel payment', CarbonImmutable::parse('2026-11-29'));
    expect($sent->refresh()->status)->toBe('sent')
        ->and($pending->refresh()->status)->toBe('cancelled')->and($pending->cancelled_at)->not->toBeNull()
        ->and($claimed->refresh()->status)->toBe('cancelled');
    acknowledgementEmailJob($pending)->handle($this->archives);
    acknowledgementEmailJob($claimed)->failed(new RuntimeException('Late worker failure'));
    expect($claimed->refresh()->status)->toBe('cancelled');
    expect(fn () => $this->send->execute($this->acknowledgement, 'new@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class);
    Mail::assertSentCount(1);
});

it('rechecks the source payment in the worker even if cancellation was not pre-recorded', function (): void {
    $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    DB::table('pas_payments')->where('id', $this->payment->id)->update(['status' => Payment::STATUS_VOIDED]);
    acknowledgementEmailJob($delivery)->handle($this->archives);
    expect($delivery->refresh()->status)->toBe('cancelled');
    Mail::assertNothingSent();
});

it('records transport failure without changing the payment or automatically retrying', function (): void {
    $key = (string) Str::uuid();
    $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, $key);
    Mail::shouldReceive('to')->once()->with('customer@example.test')->andThrow(new RuntimeException('Transport unavailable'));
    $job = acknowledgementEmailJob($delivery);
    $job->handle($this->archives);
    $job->handle($this->archives);
    expect($delivery->refresh()->status)->toBe('failed')->and($delivery->last_error)->toContain('could not be confirmed')
        ->and($this->payment->refresh()->status)->toBe('posted')
        ->and($this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, $key)->id)->toBe($delivery->id);
    Bus::assertDispatchedTimes(DeliverPaymentAcknowledgementEmail::class, 1);
});

it('records queue failures after commit without changing the issued document', function (): void {
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));
    $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect($delivery->status)->toBe('failed')->and($delivery->last_error)->toContain('could not be queued')
        ->and($this->payment->refresh()->status)->toBe('posted');
    Mail::assertNothingSent();
});

it('refuses another tenant and a missing tenant for manual requests and queued work', function (): void {
    $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $job = acknowledgementEmailJob($delivery);
    School::factory()->create()->makeCurrent();
    expect(fn () => $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class)
        ->and(fn () => $job->handle($this->archives))->toThrow(DomainException::class);
    Tenant::forgetCurrent();
    expect(fn () => $job->handle($this->archives))->toThrow(DomainException::class);
    Mail::assertNothingSent();
});

it('delivers after commit with the captured tenant even if the caller changes tenant', function (): void {
    Bus::swap($this->dispatcher);
    $other = School::factory()->create();
    $delivery = DB::transaction(function () use ($other): PaymentAcknowledgementDelivery {
        $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
        Mail::assertNothingSent();
        $other->makeCurrent();

        return $delivery;
    });
    expect(Tenant::current()->id)->toBe($other->id);
    $this->school->execute(function () use ($delivery): void {
        expect($delivery->refresh()->status)->toBe('sent');
    });
    Mail::assertSentCount(1);
});

it('retains immutable encrypted delivery history and rejects damaged attachments', function (): void {
    $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect(DB::table('pas_payment_acknowledgement_deliveries')->value('recipient'))->not->toContain('customer@example.test')
        ->and(DB::table('pas_payment_acknowledgement_deliveries')->value('payload'))->not->toContain('Original Organisation');
    expect(fn () => $delivery->update(['recipient' => 'replacement@example.test']))->toThrow(DomainException::class)
        ->and(fn () => $delivery->delete())->toThrow(DomainException::class)
        ->and(fn () => (new PaymentAcknowledgementIssuedMail($delivery->payload, 'bad base64%'))->attachments())->toThrow(DomainException::class);
});

it('fails closed if the original archive is missing before a manual send', function (): void {
    DB::table('pas_document_archives')->where('document_type', 'payment_ack')->where('document_id', $this->acknowledgement->id)->delete();
    expect(fn () => $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class, 'cannot be reconstructed');
    expect(PaymentAcknowledgementDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
});

it('fails delivery if archived bytes become corrupt after queuing', function (): void {
    $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    DB::table('pas_document_archives')->where('id', $delivery->document_archive_id)->update(['sha256' => str_repeat('0', 64)]);
    acknowledgementEmailJob($delivery)->handle($this->archives);
    expect($delivery->refresh()->status)->toBe('failed');
    Mail::assertNothingSent();
});

it('does not resend a previously claimed job and records its timeout separately', function (): void {
    $delivery = $this->send->execute($this->acknowledgement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $delivery->update(['attempted_at' => now()]);
    $job = acknowledgementEmailJob($delivery);
    $job->handle($this->archives);
    Mail::assertNothingSent();
    $job->failed(new RuntimeException('Timeout'));
    expect($delivery->refresh()->status)->toBe('failed')->and($delivery->failed_at)->not->toBeNull();
});
