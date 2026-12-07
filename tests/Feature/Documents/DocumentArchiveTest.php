<?php

declare(strict_types=1);

use App\Actions\Accounting\SendInvoiceEmail;
use App\Exports\PayrollSummaryReportExport;
use App\Exports\StatutoryContributionExport;
use App\Mail\InvoiceIssuedMail;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Services\Accounting\InvoicePdf;
use App\Services\Documents\DocumentArchiveStore;
use App\Services\Documents\PayslipDocument;
use App\Services\SchoolLogo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Models\Tenant;

beforeEach(function (): void {
    useLmsSqliteMirror();
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->id();
        $table->string('full_name')->nullable();
        $table->string('staff_no')->nullable();
        $table->string('email')->nullable();
    });
    Storage::fake(SchoolLogo::DISK);
    $this->school = Tenant::current();
    $this->school->forceFill(['registered_name' => 'Original Employer', 'base_currency' => 'AED', 'currency_display' => 'code'])->save();
});

it('retains exact issued invoice bytes and branding after organisation edits', function (): void {
    $logos = app(SchoolLogo::class);
    $oldLogo = $logos->store($this->school, UploadedFile::fake()->image('old.png'));
    $this->school->forceFill(['logo_path' => $oldLogo])->save();
    $invoice = Invoice::factory()->purchase()->create(['status' => Invoice::STATUS_APPROVED, 'total_centavos' => 5_900_050]);
    $pdf = app(InvoicePdf::class);
    $pdf->captureIssued($invoice);
    $before = $pdf->bytes($invoice);
    $archive = app(DocumentArchiveStore::class)->find($invoice);
    expect($archive->html)->toContain('AED 59,000.50')->toContain('Original Employer');

    $this->school->forceFill([
        'registered_name' => 'Updated Employer',
        'currency_display' => 'hidden',
        'logo_path' => $logos->store($this->school, UploadedFile::fake()->image('new.png', 15, 15)),
    ])->save();

    expect($pdf->bytes($invoice->fresh()))->toBe($before)
        ->and($archive->fresh()->reconstructed)->toBeFalse()
        ->and(DB::table('pas_document_archives')->value('html'))->not->toContain('Original Employer');
    Storage::disk(SchoolLogo::DISK)->assertExists($oldLogo);
});

it('uses current settings for drafts and identifies their currency in hidden mode', function (): void {
    $invoice = Invoice::factory()->purchase()->create(['total_centavos' => 5_900_050]);
    $pdf = app(InvoicePdf::class);
    expect($pdf->bytes($invoice))->toStartWith('%PDF');
    $this->school->forceFill(['registered_name' => 'Updated Employer', 'currency_display' => 'hidden'])->save();
    $html = view('invoices.pdf', ['invoice' => $invoice, 'seller' => $this->school, 'logo' => null])->render();
    expect($html)->toContain('Updated Employer')->toContain('Currency: AED')->toContain('59,000.50')->not->toContain('AED 59,000.50');
    expect(DocumentArchive::query()->count())->toBe(0);
});

it('labels and freezes the first reconstruction of legacy issued documents', function (): void {
    $invoice = Invoice::factory()->purchase()->create(['status' => Invoice::STATUS_APPROVED, 'total_centavos' => 100]);
    $pdf = app(InvoicePdf::class);
    $before = $pdf->bytes($invoice);
    $archive = app(DocumentArchiveStore::class)->find($invoice);
    expect($archive->reconstructed)->toBeTrue()->and($archive->html)->toContain('Reconstructed copy');
    $this->school->forceFill(['registered_name' => 'Another name'])->save();
    expect($pdf->bytes($invoice))->toBe($before);
});

it('rejects another tenant and a missing tenant even when handed a loaded model', function (): void {
    $invoice = Invoice::factory()->purchase()->create(['status' => Invoice::STATUS_APPROVED]);
    app(InvoicePdf::class)->captureIssued($invoice);
    $archive = app(DocumentArchiveStore::class)->find($invoice);
    School::factory()->create()->makeCurrent();
    expect(fn () => app(InvoicePdf::class)->bytes($invoice))->toThrow(DomainException::class)
        ->and(fn () => app(DocumentArchiveStore::class)->bytes($archive))->toThrow(DomainException::class);
    Tenant::forgetCurrent();
    expect(fn () => app(InvoicePdf::class)->bytes($invoice))->toThrow(DomainException::class);
});

it('preserves the original when delivering a visibly voided copy', function (): void {
    $invoice = Invoice::factory()->purchase()->create(['status' => Invoice::STATUS_APPROVED]);
    $pdf = app(InvoicePdf::class);
    $pdf->captureIssued($invoice);
    $original = $pdf->bytes($invoice);
    $archive = app(DocumentArchiveStore::class)->find($invoice);
    $invoice->forceFill(['status' => Invoice::STATUS_VOIDED])->save();
    expect($pdf->bytes($invoice))->not->toBe($original)
        ->and(app(DocumentArchiveStore::class)->bytes($archive->fresh()))->toBe($original);
});

it('archives employee identity, branding, amounts and display when payroll posts', function (): void {
    $run = PayrollRun::factory()->create(['status' => PayrollRun::STATUS_POSTED]);
    $slip = Payslip::factory()->for($run, 'payrollRun')->create();
    DB::table('sm_staffs')->insert(['id' => $slip->lms_staff_id, 'full_name' => 'Original Employee']);
    $service = app(PayslipDocument::class);
    $service->captureRun($run);
    $original = $service->bytes($run, $slip);
    $this->school->forceFill(['registered_name' => 'New Employer', 'currency_display' => 'hidden'])->save();
    DB::table('sm_staffs')->where('id', $slip->lms_staff_id)->update(['full_name' => 'New Employee']);
    expect($service->bytes($run, $slip))->toBe($original)
        ->and($service->viewModel($run, $slip)['employee']['full_name'])->toBe('Original Employee')
        ->and($service->viewModel($run, $slip)['currencyDisplay'])->toBe('code');
});

it('keeps export metadata explicit and decimals exact', function (): void {
    $export = new PayrollSummaryReportExport([], now()->toImmutable(), now()->toImmutable());
    expect($export->title())->toContain('AED')
        ->and($export->properties()['description'])->toContain('Currency: AED');
    $statutory = new StatutoryContributionExport;
    expect($statutory->headings())->toContain('currency');
});

it('reads draft metadata without creating an archive', function (): void {
    $invoice = Invoice::factory()->purchase()->create();
    expect(app(InvoicePdf::class)->metadata($invoice)['currency'])->toBe('AED')
        ->and(DocumentArchive::query()->count())->toBe(0);
});

it('rejects changes to an issued archive and detects corrupted stored bytes', function (): void {
    $invoice = Invoice::factory()->purchase()->create(['status' => Invoice::STATUS_APPROVED]);
    app(InvoicePdf::class)->captureIssued($invoice);
    $archive = app(DocumentArchiveStore::class)->find($invoice);
    expect(fn () => $archive->update(['currency_display' => 'hidden']))->toThrow(DomainException::class);
    DB::table('pas_document_archives')->where('id', $archive->id)->update(['sha256' => str_repeat('0', 64)]);
    expect(fn () => app(InvoicePdf::class)->bytes($invoice))->toThrow(DomainException::class, 'integrity check');
});

it('emails the archived currency and branding even after display changes', function (): void {
    Mail::fake();
    $invoice = Invoice::factory()->sales()->create(['status' => Invoice::STATUS_APPROVED, 'total_centavos' => 5_900_050]);
    app(InvoicePdf::class)->captureIssued($invoice);
    $this->school->forceFill(['registered_name' => 'New Employer', 'currency_display' => 'hidden'])->save();
    app(SendInvoiceEmail::class)->execute($invoice, 'payer@example.test');
    Mail::assertQueued(InvoiceIssuedMail::class, fn ($mail): bool => $mail->amount === 'AED 59,000.50' && $mail->schoolName === 'Original Employer'
    );
});
