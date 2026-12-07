<?php

declare(strict_types=1);

use App\Actions\Accounting\SendContactStatementEmail;
use App\Jobs\Accounting\DeliverContactStatementEmail;
use App\Mail\ContactStatementIssuedMail;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementArchive;
use App\Models\Pas\ContactStatementDelivery;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\ContactStatementDocuments;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Multitenancy\Models\Tenant;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00:00'));
    $this->school = School::current();
    $this->contact = Contact::factory()->both()->create(['name' => 'Original customer', 'email' => 'customer@example.test']);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->documents = app(ContactStatementDocuments::class);
    $this->dispatcher = Bus::getFacadeRoot();
    Bus::fake();
    Mail::fake();
    $this->statement = soaEmailStatementFixture($this->contact, $this->actor);
    $this->sendStatement = app(SendContactStatementEmail::class);
});

function soaEmailStatementFixture(Contact $contact, User $actor, string $type = 'customer'): ContactStatement
{
    return DB::transaction(function () use ($contact, $actor, $type): ContactStatement {
        $statement = ContactStatement::factory()->make([
            'contact_id' => $contact->id, 'issued_by_user_id' => $actor->id,
            'from_date' => '2026-11-01', 'to_date' => '2026-11-30', 'currency' => 'AED', 'type' => $type,
        ]);
        $snapshot = $statement->snapshot;
        $snapshot['organisation']['name'] = 'Original organisation';
        $snapshot['organisation']['email'] = 'office@example.test';
        $snapshot['closing'] = ['unpaid_centavos' => 900_050, 'unapplied_credit_centavos' => 100_000, 'advance_centavos' => 25_000, 'net_centavos' => 775_050];
        $snapshot['evidence'] = ['internal_note' => 'Private reconciliation evidence'];
        $statement->snapshot = $snapshot;
        $statement->save();
        app(ContactStatementDocuments::class)->captureIssued($statement);

        return $statement;
    });
}

function soaEmailJob(ContactStatementDelivery $delivery): DeliverContactStatementEmail
{
    return new DeliverContactStatementEmail($delivery->school_id, $delivery->contact_statement_id, $delivery->id);
}

it('does not send on statement creation and queues a requested PDF only after the outer commit', function (): void {
    Bus::assertNothingDispatched();
    Mail::assertNothingSent();
    DB::transaction(function (): void {
        $delivery = $this->sendStatement->execute($this->statement, ' override@example.test ', $this->actor->id, (string) Str::uuid());
        expect($delivery->recipient)->toBe('override@example.test')->and($delivery->status)->toBe('queued');
        Bus::assertNothingDispatched();
    });
    Bus::assertDispatchedTimes(DeliverContactStatementEmail::class, 1);
    Mail::assertNothingSent();
});

it('rolls back the request without dispatching on an outer rollback', function (): void {
    expect(fn () => DB::transaction(function (): void {
        $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
        throw new RuntimeException('Rollback email request');
    }))->toThrow(RuntimeException::class);
    expect(ContactStatementDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
});

it('deduplicates retries blocks overlapping sends and permits deliberate resend after completion', function (): void {
    $key = (string) Str::uuid();
    $first = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, $key);
    expect($this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, $key)->id)->toBe($first->id);
    expect(fn () => $this->sendStatement->execute($this->statement, 'other@example.test', $this->actor->id, $key))->toThrow(DomainException::class, 'different statement or recipient');
    expect(fn () => $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class, 'already queued or sending');
    $other = soaEmailStatementFixture($this->contact, $this->actor);
    expect(fn () => $this->sendStatement->execute($other, 'customer@example.test', $this->actor->id, $key))->toThrow(DomainException::class, 'different statement or recipient');
    soaEmailJob($first)->handle($this->documents);
    $resend = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect($resend->id)->not->toBe($first->id)->and(ContactStatementDelivery::query()->count())->toBe(2);
    Bus::assertDispatchedTimes(DeliverContactStatementEmail::class, 2);
});

it('validates the recipient and request key before saving a delivery', function (string $email, string $key): void {
    expect(fn () => $this->sendStatement->execute($this->statement, $email, $this->actor->id, $key))->toThrow(ValidationException::class);
    expect(ContactStatementDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
})->with([
    ['invalid', 'fd38a88a-c55b-426e-bce8-94ba70c4bc62'],
    ["customer@example.test\r\nBcc: victim@example.test", 'fd38a88a-c55b-426e-bce8-94ba70c4bc62'],
    ['customer@example.test', 'invalid'],
]);

it('sends the exact frozen PDF and metadata once without changing statements or balances', function (): void {
    $bytes = $this->documents->bytes($this->statement, 'pdf');
    $before = DB::table('pas_contact_statements')->get()->toJson();
    $archiveBefore = DB::table('pas_contact_statement_archives')->get()->toJson();
    $delivery = $this->sendStatement->execute($this->statement, 'override@example.test', $this->actor->id, (string) Str::uuid());
    $this->school->update(['registered_name' => 'Changed organisation', 'currency_display' => 'hidden']);
    $this->contact->update(['name' => 'Changed customer']);
    $job = soaEmailJob($delivery);
    $job->handle($this->documents);
    $job->handle($this->documents);
    expect($delivery->refresh()->status)->toBe('sent')->and($delivery->sent_at)->not->toBeNull()
        ->and(DB::table('pas_contact_statements')->get()->toJson())->toBe($before)
        ->and(DB::table('pas_contact_statement_archives')->get()->toJson())->toBe($archiveBefore)
        ->and(DB::table('pas_journal_entries')->count())->toBe(0);
    Mail::assertSent(ContactStatementIssuedMail::class, function (ContactStatementIssuedMail $mail) use ($bytes): bool {
        expect(base64_decode($mail->pdfBase64, true))->toBe($bytes)
            ->and($mail->document)->not->toHaveKeys(['evidence', 'warnings', 'blocking_errors'])
            ->and($mail->render())->toContain('Original organisation', 'Original customer', 'AED 9,000.50', 'AED 7,750.50', '1 November 2026', '30 November 2026')
            ->not->toContain('Changed organisation', 'Changed customer', 'Private reconciliation evidence')
            ->and($mail->envelope()->replyTo[0]->address)->toBe('office@example.test');
        $mail->assertHasAttachedData($bytes, $mail->document['filename'], ['mime' => 'application/pdf']);

        return $mail->hasTo('override@example.test');
    });
    Mail::assertSentCount(1);
});

it('keeps supplier statement wording and its saved balances in the email', function (): void {
    $statement = soaEmailStatementFixture($this->contact, $this->actor, 'supplier');
    $delivery = $this->sendStatement->execute($statement, 'supplier@example.test', $this->actor->id, (string) Str::uuid());
    soaEmailJob($delivery)->handle($this->documents);
    Mail::assertSent(ContactStatementIssuedMail::class, function (ContactStatementIssuedMail $mail): bool {
        expect($mail->render())->toContain('supplier statement', 'Unpaid bills')->not->toContain('Unpaid invoices');

        return true;
    });
});

it('exposes a committed sending claim and never resends an already claimed worker', function (): void {
    $delivery = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $delivery->update(['status' => 'sending', 'attempted_at' => now()]);
    $job = soaEmailJob($delivery);
    $job->handle($this->documents);
    Mail::assertNothingSent();
    expect(fn () => $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class, 'already queued or sending');
    $job->failed(new RuntimeException('Worker timeout'));
    expect($delivery->refresh()->status)->toBe('failed')->and($delivery->last_error)->toContain('could not be confirmed');
});

it('records transport failure without automatically retrying or changing the saved statement', function (): void {
    $delivery = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    Mail::shouldReceive('to')->once()->with('customer@example.test')->andReturnUsing(function () use ($delivery): never {
        expect($delivery->fresh()->status)->toBe('sending');
        throw new RuntimeException('Transport unavailable');
    });
    $job = soaEmailJob($delivery);
    $job->handle($this->documents);
    $job->handle($this->documents);
    expect($delivery->refresh()->status)->toBe('failed')->and($delivery->last_error)->toContain('could not be confirmed')
        ->and($this->statement->fresh()->snapshot['closing']['net_centavos'])->toBe(775_050);
});

it('does not let a late failure overwrite a completed delivery or a newer resend', function (): void {
    $first = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    soaEmailJob($first)->handle($this->documents);
    $second = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    soaEmailJob($first)->failed(new RuntimeException('Late first-job error'));
    expect($first->refresh()->status)->toBe('sent')->and($second->refresh()->status)->toBe('queued');
});

it('records queue dispatch failure after commit without rolling back the saved statement', function (): void {
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));
    $delivery = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect($delivery->status)->toBe('failed')->and($delivery->last_error)->toContain('could not be queued')
        ->and(ContactStatement::query()->count())->toBe(1);
    Mail::assertNothingSent();
});

it('refuses another tenant or no tenant in the action and worker', function (): void {
    $delivery = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $job = soaEmailJob($delivery);
    School::factory()->create()->makeCurrent();
    expect(fn () => $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class)
        ->and(fn () => $job->handle($this->documents))->toThrow(DomainException::class);
    Tenant::forgetCurrent();
    expect(fn () => $job->handle($this->documents))->toThrow(DomainException::class);
    Mail::assertNothingSent();
});

it('dispatches after commit in the captured tenant even if the caller switches organisation', function (): void {
    Bus::swap($this->dispatcher);
    $other = School::factory()->create();
    $delivery = DB::transaction(function () use ($other): ContactStatementDelivery {
        $delivery = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
        $other->makeCurrent();
        Mail::assertNothingSent();

        return $delivery;
    });
    expect(School::current()->id)->toBe($other->id);
    $this->school->execute(function () use ($delivery): void {
        expect($delivery->refresh()->status)->toBe('sent');
    });
    Mail::assertSentCount(1);
});

it('encrypts and preserves the original delivery request and rejects invalid attachment bytes', function (): void {
    $delivery = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    expect(DB::table('pas_contact_statement_deliveries')->value('recipient'))->not->toContain('customer@example.test')
        ->and(DB::table('pas_contact_statement_deliveries')->value('payload'))->not->toContain('Original organisation');
    expect(fn () => $delivery->update(['recipient' => 'changed@example.test']))->toThrow(DomainException::class)
        ->and(fn () => $delivery->delete())->toThrow(DomainException::class)
        ->and(fn () => (new ContactStatementIssuedMail($delivery->payload, base64_encode('not pdf')))->attachments())->toThrow(DomainException::class);
});

it('fails closed when the original archive is missing before a send request', function (): void {
    DB::table('pas_contact_statement_archives')->where('contact_statement_id', $this->statement->id)->delete();
    expect(fn () => $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class, 'cannot be reconstructed');
    expect(ContactStatementDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
});

it('rejects archive corruption before queuing and after a queued request', function (): void {
    $archive = ContactStatementArchive::query()->sole();
    DB::table('pas_contact_statement_archives')->where('id', $archive->id)->update(['pdf_sha256' => str_repeat('0', 64)]);
    expect(fn () => $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid()))->toThrow(DomainException::class, 'integrity check');
    expect(ContactStatementDelivery::query()->count())->toBe(0);
    DB::table('pas_contact_statement_archives')->where('id', $archive->id)->update(['pdf_sha256' => $archive->pdf_sha256]);
    $delivery = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    DB::table('pas_contact_statement_archives')->where('id', $archive->id)->update(['pdf_sha256' => str_repeat('0', 64)]);
    soaEmailJob($delivery)->handle($this->documents);
    expect($delivery->refresh()->status)->toBe('failed');
    Mail::assertNothingSent();
});

it('rejects forged statement and archive bindings in queued work without sending another document', function (): void {
    $delivery = $this->sendStatement->execute($this->statement, 'customer@example.test', $this->actor->id, (string) Str::uuid());
    $other = soaEmailStatementFixture($this->contact, $this->actor);
    $forged = new DeliverContactStatementEmail($this->school->id, $other->id, $delivery->id);
    expect(fn () => $forged->handle($this->documents))->toThrow(ModelNotFoundException::class);
    expect($delivery->refresh()->status)->toBe('queued');
    DB::table('pas_contact_statement_deliveries')->where('id', $delivery->id)->update([
        'contact_statement_archive_id' => ContactStatementArchive::query()->where('contact_statement_id', $other->id)->value('id'),
    ]);
    soaEmailJob($delivery)->handle($this->documents);
    expect($delivery->refresh()->status)->toBe('failed');
    Mail::assertNothingSent();
});
