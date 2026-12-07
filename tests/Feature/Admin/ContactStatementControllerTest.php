<?php

declare(strict_types=1);

use App\Actions\Accounting\SaveContactStatement;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementArchive;
use App\Models\Pas\ContactStatementDelivery;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\Reports\ContactStatementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-29'));
    $this->officer = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->officer->syncRoles(['payroll-officer']);
    $this->contact = Contact::factory()->both()->create(['name' => 'Dual role contact']);
    $this->filter = ['contact_id' => $this->contact->id, 'type' => 'customer', 'from' => '2026-11-01', 'to' => '2026-11-30'];
    $preview = app(ContactStatementService::class)->build($this->contact, 'customer', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
    $this->payload = [...$this->filter, 'preview_fingerprint' => $preview['source_fingerprint'], 'creation_key' => (string) Str::uuid()];
});

function controllerIssuedStatement(): ContactStatement
{
    return app(SaveContactStatement::class)->execute(test()->contact, 'customer', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), test()->officer->id, test()->payload['preview_fingerprint'], test()->payload['creation_key']);
}

it('previews without issuing or locking currency and saves a downloadable pair on demand', function (): void {
    $schoolBefore = hash('sha256', DB::table('pas_schools')->where('id', School::current()->id)->get()->toJson());
    $this->actingAs($this->officer)->get(route('admin.reports.contact-statements.index', $this->filter))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/reports/contact-statements/index')
            ->where('preview.closing.net_centavos', 0)->where('preview.period.from', '2026-11-01')->where('can.save', true));
    expect(ContactStatement::query()->count())->toBe(0);
    $this->post(route('admin.reports.contact-statements.store'), $this->payload)->assertSessionHasNoErrors();
    $statement = ContactStatement::query()->sole();
    $this->post(route('admin.reports.contact-statements.store'), $this->payload)->assertRedirect(route('admin.reports.contact-statements.show', $statement));
    expect(ContactStatement::query()->count())->toBe(1)->and(ContactStatementArchive::query()->count())->toBe(1)
        ->and(hash('sha256', DB::table('pas_schools')->where('id', School::current()->id)->get()->toJson()))->toBe($schoolBefore);
    $this->get(route('admin.reports.contact-statements.show', $statement))->assertInertia(fn (Assert $page) => $page
        ->where('statement.number', 'SOA-2026-00001')->where('statement.snapshot.contact.name', 'Dual role contact')->where('can.download', true));
    $this->get(route('admin.reports.contact-statements.download', [$statement, 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('admin.reports.contact-statements.download', [$statement, 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->get(route('admin.reports.contact-statements.download', [$statement, 'csv']))->assertNotFound();
});

it('preserves accounting role boundaries for previews saving and downloads', function (string $role, bool $read, bool $save): void {
    $statement = controllerIssuedStatement();
    $user = User::factory()->withoutLmsMirror()->create()->refresh();
    $user->syncRoles([$role]);
    $this->actingAs($user);
    $preview = $this->get(route('admin.reports.contact-statements.index', $this->filter));
    $read ? $preview->assertOk() : $preview->assertForbidden();
    $download = $this->get(route('admin.reports.contact-statements.download', [$statement, 'pdf']));
    $read ? $download->assertOk() : $download->assertForbidden();
    $response = $this->post(route('admin.reports.contact-statements.store'), [...$this->payload, 'creation_key' => (string) Str::uuid()]);
    $save ? $response->assertSessionHasNoErrors() : $response->assertForbidden();
})->with([
    ['super-admin', true, true], ['accountant', true, true], ['payroll-officer', true, true],
    ['auditor', true, false], ['hr', false, false], ['platform-admin', true, true],
]);

it('rejects foreign contacts and statements even for platform administrators', function (): void {
    $statement = controllerIssuedStatement();
    $other = School::factory()->create();
    $other->makeCurrent();
    $admin = User::factory()->withoutLmsMirror()->create()->refresh();
    $admin->syncRoles(['platform-admin']);
    $this->actingAs($admin);
    $this->get(route('admin.reports.contact-statements.index', $this->filter))->assertNotFound();
    $this->post(route('admin.reports.contact-statements.store'), $this->payload)->assertNotFound();
    $this->get(route('admin.reports.contact-statements.show', $statement))->assertNotFound();
    $this->get(route('admin.reports.contact-statements.download', [$statement, 'xlsx']))->assertNotFound();
});

it('keeps customer and supplier issued copy lists separate for a dual role contact', function (): void {
    $statement = controllerIssuedStatement();
    $this->actingAs($this->officer)->get(route('admin.reports.contact-statements.index', $this->filter))
        ->assertInertia(fn (Assert $page) => $page->has('saved_statements.data', 1));
    $this->get(route('admin.reports.contact-statements.index', [...$this->filter, 'type' => 'supplier']))
        ->assertInertia(fn (Assert $page) => $page->where('preview.type', 'supplier')->has('saved_statements.data', 0));
    $this->contact->update(['name' => 'Renamed contact']);
    $this->get(route('admin.reports.contact-statements.show', $statement))
        ->assertInertia(fn (Assert $page) => $page->where('statement.contact_name', 'Dual role contact'));
});

it('validates dates type fingerprint and save keys before creating records', function (): void {
    $this->actingAs($this->officer)->post(route('admin.reports.contact-statements.store'), [
        ...$this->payload, 'to' => '2026-10-31', 'type' => 'combined', 'preview_fingerprint' => 'wrong', 'creation_key' => 'wrong',
    ])->assertSessionHasErrors(['to', 'type', 'preview_fingerprint', 'creation_key']);
    $this->post(route('admin.reports.contact-statements.store'), [...$this->payload, 'preview_fingerprint' => hash('sha256', 'stale')])->assertSessionHasErrors('statement');
    expect(ContactStatement::query()->count())->toBe(0);
});

it('returns an understandable validation error for an incompatible contact side', function (): void {
    $this->contact->update(['is_supplier' => false]);
    $this->actingAs($this->officer)->get(route('admin.reports.contact-statements.index', [...$this->filter, 'type' => 'supplier']))->assertSessionHasErrors('contact_id');
});

it('reports missing archives without reconstructing financial history', function (): void {
    $statement = controllerIssuedStatement();
    DB::table('pas_contact_statement_archives')->where('contact_statement_id', $statement->id)->delete();
    $this->actingAs($this->officer)->get(route('admin.reports.contact-statements.download', [$statement, 'pdf']))
        ->assertRedirect(route('admin.reports.contact-statements.show', $statement))->assertSessionHas('error');
    expect(ContactStatementArchive::query()->count())->toBe(0);
});

it('queues a saved statement PDF with an explicit recipient and exposes bounded email history', function (): void {
    Bus::fake();
    Mail::fake();
    $statement = controllerIssuedStatement();
    $this->contact->update(['email' => 'current@example.test']);
    $payload = ['email' => 'chosen@example.test', 'idempotency_key' => (string) Str::uuid()];
    $this->actingAs($this->officer)->from(route('admin.reports.contact-statements.show', $statement))
        ->post(route('admin.reports.contact-statements.send', $statement), $payload)
        ->assertRedirect(route('admin.reports.contact-statements.show', $statement))->assertSessionHasNoErrors();
    $this->post(route('admin.reports.contact-statements.send', $statement), $payload)->assertSessionHasNoErrors();
    expect(ContactStatementDelivery::query()->count())->toBe(1);
    $this->get(route('admin.reports.contact-statements.show', $statement))->assertInertia(fn (Assert $page) => $page
        ->where('can.send', true)->where('statement.recipient_email', 'current@example.test')
        ->has('statement.deliveries', 1)->where('statement.deliveries.0.recipient', 'chosen@example.test')
        ->where('statement.deliveries.0.status', 'queued')->missing('statement.deliveries.0.payload')->missing('statement.deliveries.0.idempotency_key'));
    Mail::assertNothingSent();
});

it('only allows accounting managers to request statement email', function (string $role, bool $allowed): void {
    Bus::fake();
    Mail::fake();
    $statement = controllerIssuedStatement();
    $actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $actor->syncRoles([$role]);
    $response = $this->actingAs($actor)->post(route('admin.reports.contact-statements.send', $statement), [
        'email' => 'customer@example.test', 'idempotency_key' => (string) Str::uuid(),
    ]);
    $allowed ? $response->assertSessionHasNoErrors() : $response->assertForbidden();
    expect(ContactStatementDelivery::query()->count())->toBe($allowed ? 1 : 0);
})->with([
    ['accountant', true], ['payroll-officer', true], ['super-admin', true], ['platform-admin', true], ['auditor', false], ['hr', false],
]);

it('rejects a foreign statement email even for a platform administrator', function (): void {
    Bus::fake();
    $statement = controllerIssuedStatement();
    $other = School::factory()->create();
    $other->makeCurrent();
    $admin = User::factory()->withoutLmsMirror()->create()->refresh();
    $admin->syncRoles(['platform-admin']);
    $this->actingAs($admin)->post(route('admin.reports.contact-statements.send', $statement), [
        'email' => 'customer@example.test', 'idempotency_key' => (string) Str::uuid(),
    ])->assertNotFound();
    expect(ContactStatementDelivery::withoutGlobalScopes()->count())->toBe(0);
});

it('returns field errors for invalid email requests and operation errors for missing saved PDFs', function (): void {
    Bus::fake();
    $statement = controllerIssuedStatement();
    $this->actingAs($this->officer)->post(route('admin.reports.contact-statements.send', $statement), [
        'email' => 'invalid', 'idempotency_key' => 'invalid',
    ])->assertSessionHasErrors(['email', 'idempotency_key']);
    DB::table('pas_contact_statement_archives')->where('contact_statement_id', $statement->id)->delete();
    $this->post(route('admin.reports.contact-statements.send', $statement), [
        'email' => 'customer@example.test', 'idempotency_key' => (string) Str::uuid(),
    ])->assertSessionHasErrors('statement');
    expect(ContactStatementDelivery::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
});
