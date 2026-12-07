<?php

declare(strict_types=1);

use App\Actions\Accounting\SendCreditNoteEmail;
use App\Jobs\Accounting\DeliverCreditNoteEmail;
use App\Mail\CreditNoteIssuedMail;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteDelivery;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\CreditNotePdf;
use App\Services\Documents\DocumentArchiveStore;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Multitenancy\Models\Tenant;

beforeEach(function (): void {
    $this->dispatcher = Bus::getFacadeRoot();
    Bus::fake();
    Mail::fake();
    $this->school = Tenant::current();
    $this->school->update(['registered_name' => 'Original Organisation', 'email' => 'office@example.test', 'base_currency' => 'AED']);
    $this->actor = User::factory()->create();
    $this->invoice = Invoice::factory()->approved()->create(['number' => 'INV-SOURCE']);
    $this->note = CreditNote::factory()->forInvoice($this->invoice)->create([
        'number' => 'CN-001', 'status' => CreditNote::STATUS_APPROVED,
        'net_centavos' => 100_050, 'tax_centavos' => 0, 'total_centavos' => 100_050,
    ]);
    app(CreditNotePdf::class)->captureIssued($this->note);
    $this->send = app(SendCreditNoteEmail::class);
    $this->archives = app(DocumentArchiveStore::class);
});

it('queues a manual recipient override only after the outer transaction commits', function (): void {
    DB::transaction(function (): void {
        $delivery = $this->send->execute($this->note, 'override@example.test', $this->actor->id, (string) Str::uuid());
        expect($delivery->status)->toBe('queued')->and($delivery->recipient)->toBe('override@example.test');
        Bus::assertNothingDispatched();
        Mail::assertNothingSent();
    });
    Bus::assertDispatched(DeliverCreditNoteEmail::class, fn ($job): bool => $job->schoolId === $this->school->id);
    Mail::assertNothingSent();
});

it('does not dispatch or retain a request rolled back by the outer transaction', function (): void {
    expect(fn () => DB::transaction(function (): void {
        $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
        throw new RuntimeException('Rollback request');
    }))->toThrow(RuntimeException::class);
    expect(CreditNoteDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
    Mail::assertNothingSent();
});

it('deduplicates request retries but permits an intentional resend with a new key', function (): void {
    $key = (string) Str::uuid();
    $first = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, $key);
    $same = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, $key);
    $resend = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect($same->id)->toBe($first->id)->and($resend->id)->not->toBe($first->id)
        ->and(CreditNoteDelivery::query()->count())->toBe(2);
    Bus::assertDispatchedTimes(DeliverCreditNoteEmail::class, 2);
    expect(fn () => $this->send->execute($this->note, 'different@example.test', $this->actor->id, $key))->toThrow(DomainException::class);
});

it('validates the explicit recipient and request key before creating delivery history', function (string $recipient, string $key): void {
    expect(fn () => $this->send->execute($this->note, $recipient, $this->actor->id, $key))->toThrow(ValidationException::class);
    expect(CreditNoteDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
})->with([
    ['not-an-email', 'c1ffae8f-1b86-4bc9-a0d5-337db7369ffd'],
    ["customer@example.test\r\nBcc: other@example.test", 'c1ffae8f-1b86-4bc9-a0d5-337db7369ffd'],
    ['customer@example.test', 'arbitrary-key'],
]);

it('refuses draft and voided notes using their fresh status', function (string $status): void {
    $stale = $this->note->fresh();
    DB::table('pas_credit_notes')->where('id', $this->note->id)->update(['status' => $status]);
    expect(fn () => $this->send->execute($stale, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class);
    Bus::assertNothingDispatched();
})->with(['draft', 'voided']);

it('sends exact archived bytes and original email appearance once', function (): void {
    $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $original = app(CreditNotePdf::class)->bytes($this->note);
    $this->school->update(['registered_name' => 'Changed Organisation', 'email' => 'new@example.test', 'currency_display' => 'hidden']);
    $job = new DeliverCreditNoteEmail($this->school->id, $delivery->id);
    $job->handle($this->archives);
    $job->handle($this->archives);

    expect($delivery->fresh()->status)->toBe('sent')
        ->and($delivery->fresh()->attempted_at)->not->toBeNull()
        ->and($delivery->fresh()->sent_at)->not->toBeNull();
    Mail::assertSent(CreditNoteIssuedMail::class, function (CreditNoteIssuedMail $mail) use ($original): bool {
        expect($mail->document['school_name'])->toBe('Original Organisation')
            ->and($mail->document['currency_display'])->toBe('code')
            ->and(base64_decode($mail->pdfBase64, true))->toBe($original)
            ->and($mail->render())->toContain('AED 1,000.50', 'INV-SOURCE')->not->toContain('/pay/', 'Pay now')
            ->and($mail->envelope()->replyTo[0]->address)->toBe('office@example.test')
            ->and($mail->envelope()->subject)->toBe('Credit note CN-001 from Original Organisation');
        $mail->assertHasAttachedData($original, 'credit-note-CN-001.pdf', ['mime' => 'application/pdf']);

        return $mail->hasTo('customer@example.test');
    });
    Mail::assertSentCount(1);
});

it('marks a queued delivery failed if the credit note was voided before sending', function (): void {
    $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $this->note->update(['status' => CreditNote::STATUS_VOIDED]);
    (new DeliverCreditNoteEmail($this->school->id, $delivery->id))->handle($this->archives);
    expect($delivery->fresh()->status)->toBe('failed')->and($delivery->fresh()->last_error)->toContain('no longer approved');
    Mail::assertNothingSent();
});

it('records transport failure without reversing approval or retrying the send', function (): void {
    $key = (string) Str::uuid();
    $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, $key);
    Mail::shouldReceive('to')->once()->with('customer@example.test')->andThrow(new RuntimeException('Transport unavailable'));
    $job = new DeliverCreditNoteEmail($this->school->id, $delivery->id);
    $job->handle($this->archives);
    $job->handle($this->archives);
    expect($delivery->fresh()->status)->toBe('failed')
        ->and($delivery->fresh()->last_error)->toContain('could not be confirmed')
        ->and($this->note->fresh()->status)->toBe('approved')
        ->and($this->send->execute($this->note, 'customer@example.test', $this->actor->id, $key)->id)->toBe($delivery->id);
    Bus::assertDispatchedTimes(DeliverCreditNoteEmail::class, 1);
});

it('records queue dispatch failure after commit without changing the credit note', function (): void {
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));
    $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect($delivery->status)->toBe('failed')->and($delivery->last_error)->toContain('could not be queued')
        ->and($this->note->fresh()->status)->toBe('approved');
    Mail::assertNothingSent();
});

it('refuses both a foreign delivery job and a missing tenant', function (): void {
    $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $job = new DeliverCreditNoteEmail($this->school->id, $delivery->id);
    School::factory()->create()->makeCurrent();
    expect(fn () => $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class)
        ->and(fn () => $job->handle($this->archives))->toThrow(DomainException::class);
    Tenant::forgetCurrent();
    expect(fn () => $job->handle($this->archives))->toThrow(DomainException::class);
    Mail::assertNothingSent();
});

it('retains immutable encrypted delivery history and refuses a corrupt attachment', function (): void {
    $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect(DB::table('pas_credit_note_deliveries')->value('recipient'))->not->toContain('customer@example.test')
        ->and(DB::table('pas_credit_note_deliveries')->value('payload'))->not->toContain('Original Organisation');
    expect(fn () => $delivery->update(['recipient' => 'changed@example.test']))->toThrow(DomainException::class)
        ->and(fn () => $delivery->delete())->toThrow(DomainException::class)
        ->and(fn () => (new CreditNoteIssuedMail($delivery->payload, 'invalid base64%'))->attachments())->toThrow(DomainException::class);
});

it('records a worker timeout without overwriting a successful delivery', function (): void {
    $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $job = new DeliverCreditNoteEmail($this->school->id, $delivery->id);
    $job->failed(new RuntimeException('Timeout'));
    expect($delivery->fresh()->status)->toBe('failed');
    $sent = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $sentJob = new DeliverCreditNoteEmail($this->school->id, $sent->id);
    $sentJob->handle($this->archives);
    $sentJob->failed(new RuntimeException('Late failure signal'));
    expect($sent->fresh()->status)->toBe('sent');
});

it('delivers through the sync queue after commit using the captured tenant context', function (): void {
    Bus::swap($this->dispatcher);
    $other = School::factory()->create();
    $delivery = DB::transaction(function () use ($other): CreditNoteDelivery {
        $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
        Mail::assertNothingSent();
        $other->makeCurrent();

        return $delivery;
    });
    expect(Tenant::current()->id)->toBe($other->id);
    $this->school->execute(function () use ($delivery): void {
        expect($delivery->fresh()->status)->toBe('sent');
    });
    Mail::assertSent(CreditNoteIssuedMail::class, fn (CreditNoteIssuedMail $mail): bool => $mail->document['school_name'] === 'Original Organisation');
    Mail::assertSentCount(1);
});

it('refuses an archive whose stored bytes fail their integrity check', function (): void {
    $delivery = $this->send->execute($this->note, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    DB::table('pas_document_archives')->where('id', $delivery->document_archive_id)->update(['sha256' => str_repeat('0', 64)]);
    (new DeliverCreditNoteEmail($this->school->id, $delivery->id))->handle($this->archives);
    expect($delivery->fresh()->status)->toBe('failed');
    Mail::assertNothingSent();
});
