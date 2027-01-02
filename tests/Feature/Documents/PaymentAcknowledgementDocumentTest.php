<?php

declare(strict_types=1);

use App\Actions\Accounting\ApplyPaymentAllocations;
use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreatePaymentAcknowledgement;
use App\Actions\Accounting\PostPayment;
use App\Actions\Accounting\VoidPayment;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\PaymentAcknowledgementPdf;
use App\Services\Documents\DocumentArchiveStore;
use App\Services\SchoolLogo;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Models\Tenant;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 10:00:00'));
    Storage::fake(SchoolLogo::DISK);
    $this->school = Tenant::current();
    $this->school->update(['registered_name' => 'Original Organisation', 'email' => 'office@example.test', 'business_address' => 'Original business address', 'base_currency' => 'AED', 'currency_display' => 'code']);
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'PA-DOC-2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->invoice = Invoice::factory()->create(['number' => 'INV-ORIGINAL', 'issue_date' => '2026-11-01']);
    $this->invoice->contact->update(['name' => 'Original Customer', 'address' => 'Original customer address']);
    InvoiceLine::factory()->forInvoice($this->invoice)->create([
        'account_id' => ChartOfAccount::query()->where('code', '4100')->firstOrFail()->id,
        'quantity' => '1.0000', 'unit_price_centavos' => 100_000, 'tax_rate_id' => null,
    ]);
    $this->invoice = app(ApproveInvoice::class)->execute($this->invoice, $this->actor->id);
    $this->payment = Payment::factory()->create([
        'contact_id' => $this->invoice->contact_id, 'payment_date' => '2026-11-05', 'amount_centavos' => 105_050,
        'cash_account_id' => ChartOfAccount::query()->where('code', '1100')->firstOrFail()->id,
        'fee_centavos' => 2_500, 'fee_account_id' => ChartOfAccount::query()->where('code', '5250')->firstOrFail()->id,
        'method' => Payment::METHOD_ONLINE, 'reference' => 'CUSTOMER-REFERENCE',
        'gateway_provider' => 'stripe', 'gateway_reference' => 'internal-gateway-reference', 'notes' => 'Internal note must remain private',
    ]);
    $this->payment = app(ApplyPaymentAllocations::class)->execute($this->payment, [['invoice_id' => $this->invoice->id, 'amount_centavos' => 100_000]]);
    $this->payment = app(PostPayment::class)->execute($this->payment, $this->actor->id);
    $this->create = app(CreatePaymentAcknowledgement::class);
    $this->pdf = app(PaymentAcknowledgementPdf::class);
    $this->archives = app(DocumentArchiveStore::class);
});

it('archives gross customer payment details while withholding internal accounting data', function (): void {
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    $archive = $this->archives->find($acknowledgement);
    expect($archive->document_type)->toBe('payment_ack')
        ->and($archive->reconstructed)->toBeFalse()
        ->and($archive->html)->toContain('AED 1,050.50', 'AED 1,000.00', 'AED 50.50', 'INV-ORIGINAL', '5 November 2026', '29 November 2026', 'CUSTOMER-REFERENCE', 'Online payment', 'not an official tax receipt')
        ->not->toContain('1,025.50', '25.00', 'Internal note must remain private', 'internal-gateway-reference', 'Bank and Merchant Fees', '/pay/', 'Pay now')
        ->and($archive->metadata)->not->toHaveKeys(['evidence', 'gateway_provider', 'gateway_reference', 'payment_id'])
        ->and($this->pdf->bytes($acknowledgement))->toStartWith('%PDF');
});

it('preserves issued bytes and appearance after branding customer and display changes', function (): void {
    $logos = app(SchoolLogo::class);
    $originalLogo = $logos->store($this->school, UploadedFile::fake()->image('original.png'));
    $this->school->update(['logo_path' => $originalLogo]);
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    $original = $this->pdf->bytes($acknowledgement);
    $this->school->update(['registered_name' => 'Changed Organisation', 'currency_display' => 'hidden', 'logo_path' => $logos->store($this->school, UploadedFile::fake()->image('new.png'))]);
    $this->invoice->contact->update(['name' => 'Changed customer', 'address' => 'Changed customer address']);
    expect($this->pdf->bytes($acknowledgement))->toBe($original)
        ->and($this->pdf->metadata($acknowledgement)['school_name'])->toBe('Original Organisation')
        ->and($this->pdf->metadata($acknowledgement)['payer_name'])->toBe('Original Customer')
        ->and($this->pdf->metadata($acknowledgement)['currency_display'])->toBe('code');
    Storage::disk(SchoolLogo::DISK)->assertExists($originalLogo);
});

it('issues an existing payment with current appearance and date even after the financial period closes', function (): void {
    $this->school->update(['currency_display' => 'hidden', 'registered_name' => 'Current Organisation']);
    AccountingPeriod::query()->update(['status' => 'closed']);
    $originalPayment = $this->payment->getAttributes();
    $journalCount = JournalEntry::query()->count();
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    $archive = $this->archives->find($acknowledgement);
    expect($archive->html)->toContain('Currency: AED', 'Current Organisation', '1,050.50')->not->toContain('AED 1,050.50')
        ->and($acknowledgement->issue_date->toDateString())->toBe('2026-11-29')
        ->and($acknowledgement->snapshot['payment_date'])->toBe('2026-11-05')
        ->and($this->payment->refresh()->getAttributes())->toBe($originalPayment)
        ->and(JournalEntry::query()->count())->toBe($journalCount);
});

it('returns a voided derivative without overwriting the issued original', function (): void {
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    $original = $this->pdf->bytes($acknowledgement);
    $archive = $this->archives->find($acknowledgement);
    app(VoidPayment::class)->execute($this->payment, $this->actor->id, 'Payment cancelled', CarbonImmutable::parse('2026-11-29'));
    expect($this->pdf->bytes($acknowledgement))->not->toBe($original)
        ->and($this->archives->bytes($archive->refresh()))->toBe($original)
        ->and($this->create->execute($this->payment->refresh(), $this->actor->id)->id)->toBe($acknowledgement->id);
});

it('never reconstructs a missing acknowledgement archive', function (): void {
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    DB::table('pas_document_archives')->where('document_type', 'payment_ack')->where('document_id', $acknowledgement->id)->delete();
    expect(fn () => $this->pdf->bytes($acknowledgement))->toThrow(DomainException::class, 'cannot be reconstructed')
        ->and(fn () => $this->pdf->metadata($acknowledgement))->toThrow(DomainException::class, 'cannot be reconstructed')
        ->and(fn () => DB::transaction(fn () => $this->pdf->captureIssued($acknowledgement->fresh())))->toThrow(DomainException::class, 'original creation transaction');
    expect(DocumentArchive::query()->where('document_type', 'payment_ack')->count())->toBe(0);
});

it('refuses foreign or missing tenant contexts and corrupt archived bytes', function (): void {
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    $archive = $this->archives->find($acknowledgement);
    School::factory()->create()->makeCurrent();
    expect(fn () => $this->pdf->bytes($acknowledgement))->toThrow(DomainException::class)
        ->and(fn () => $this->pdf->metadata($acknowledgement))->toThrow(DomainException::class);
    Tenant::forgetCurrent();
    expect(fn () => $this->pdf->bytes($acknowledgement))->toThrow(DomainException::class);
    $this->school->makeCurrent();
    DB::table('pas_document_archives')->where('id', $archive->id)->update(['sha256' => str_repeat('0', 64)]);
    expect(fn () => $this->pdf->bytes($acknowledgement))->toThrow(DomainException::class, 'integrity check');
});

it('downloads the exact archived PDF with a safe filename', function (): void {
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    $response = $this->pdf->download($acknowledgement);
    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain($this->pdf->filename($acknowledgement))
        ->and($response->getContent())->toBe($this->pdf->bytes($acknowledgement));
    $acknowledgement->number = 'PA/2026 001';
    expect($this->pdf->filename($acknowledgement))->toBe('payment-receipt-PA-2026-001.pdf');
});

it('prints the ledger entry and the organisation tax label on a new receipt', function (): void {
    $this->school->update(['tin' => '100-200-300', 'tax_id_label' => 'TRN']);
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    expect($this->archives->find($acknowledgement)->html)
        ->toContain('Payment receipt', 'Ledger entry: '.$this->payment->journalEntry->entry_number, 'TRN: 100-200-300')
        ->not->toContain('cknowledgement', 'class="watermark"');
});

it('keeps an already issued acknowledgement exactly as it was archived', function (): void {
    $acknowledgement = $this->create->execute($this->payment, $this->actor->id);
    $oldPdf = $this->archives->render('<html><body>Payment acknowledgement PA-OLD</body></html>');
    DB::table('pas_document_archives')->where('document_type', 'payment_ack')->where('document_id', $acknowledgement->id)
        ->update(['pdf_base64' => Crypt::encryptString(base64_encode($oldPdf)), 'sha256' => hash('sha256', $oldPdf)]);
    expect($this->pdf->bytes($acknowledgement))->toBe($oldPdf);
});
