<?php

declare(strict_types=1);

use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateInvoiceDraft;
use App\Actions\Accounting\SaveContactStatement;
use App\Mail\ContactStatementIssuedMail;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatementDelivery;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\ContactStatementDocuments;
use App\Services\Accounting\Reports\ContactStatementService;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

it('sends the saved statement PDF after confirmation and records a deliberate resend without changing balances', function (): void {
    useLmsSqliteMirror();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00:00', 'Asia/Manila'));
    School::current()->forceFill(['name' => 'PHP Demo School', 'registered_name' => 'PHP Demo School', 'base_currency' => 'PHP', 'currency_display' => 'code'])->save();
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'SOA-EMAIL-2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $actor = User::factory()->withoutLmsMirror()->create();
    $actor->syncRoles(['accountant']);
    $this->actingAs($actor);
    $contact = Contact::factory()->customer()->create(['name' => 'Demo Family — Tuition Example', 'email' => 'client-verification@example.test']);
    $draft = app(CreateInvoiceDraft::class)->execute([
        'type' => 'sales', 'contact_id' => $contact->id, 'issue_date' => '2026-11-25', 'due_date' => '2026-11-30', 'is_vat_inclusive' => false,
    ], [[
        'description' => 'Fictional outstanding tuition', 'quantity' => '1', 'unit_price_centavos' => 800_000,
        'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id, 'tax_rate_id' => null,
    ]]);
    app(ApproveInvoice::class)->execute($draft, $actor->id);
    $from = CarbonImmutable::parse('2026-11-01');
    $to = CarbonImmutable::parse('2026-11-30');
    $preview = app(ContactStatementService::class)->build($contact, 'customer', $from, $to);
    $statement = app(SaveContactStatement::class)->execute($contact, 'customer', $from, $to, $actor->id, $preview['source_fingerprint'], (string) Str::uuid());
    $originalPdf = app(ContactStatementDocuments::class)->bytes($statement, 'pdf');
    Mail::assertNothingSent();

    $page = visit('/admin/reports/contact-statements/'.$statement->id)->withTimezone('Asia/Manila');
    $page->resize(1280, 1000)
        ->assertSee('PHP 8,000.00')
        ->assertSee('No email has been requested for this statement.')
        ->click('Send by email')
        ->assertSee('Email '.$statement->number)
        ->assertValue('#statement-recipient-email', 'client-verification@example.test')
        ->screenshotElement('[role="dialog"]', filename: 'soa-email-dialog')
        ->screenshot(filename: 'soa-email-confirmation')
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: 'soa-email-confirmation-mobile')
        ->resize(1280, 1000)
        ->click('Send PDF')
        ->assertSee('Sent')
        ->assertSee('client-verification@example.test')
        ->assertSee('inbox receipt is not confirmed')
        ->assertNoJavaScriptErrors()
        ->assertNotPresent('[role="dialog"]')
        ->screenshotElement('[data-slot="card"]:has-text("Statement email")', filename: 'soa-email-history-card')
        ->screenshot(filename: 'soa-email-sent-history');

    expect(ContactStatementDelivery::query()->count())->toBe(1)
        ->and(ContactStatementDelivery::query()->sole()->status)->toBe('sent')
        ->and($statement->fresh()->snapshot['closing']['unpaid_centavos'])->toBe(800_000);
    Mail::assertSent(ContactStatementIssuedMail::class, function (ContactStatementIssuedMail $mail) use ($originalPdf): bool {
        $mail->assertHasAttachedData($originalPdf, $mail->document['filename'], ['mime' => 'application/pdf']);

        return $mail->hasTo('client-verification@example.test');
    });
    Mail::assertSentCount(1);

    $page->click('Send again')->assertSee('This creates a new send request.')->click('Cancel');
    expect(ContactStatementDelivery::query()->count())->toBe(1);
    $page->click('Send again')->click('Send PDF')->assertSee('Sent')->assertNoJavaScriptErrors();
    expect(ContactStatementDelivery::query()->count())->toBe(2)
        ->and(app(ContactStatementDocuments::class)->bytes($statement, 'pdf'))->toBe($originalPdf);
    Mail::assertSentCount(2);
});
