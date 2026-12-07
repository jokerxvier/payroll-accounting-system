<?php

declare(strict_types=1);

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteLine;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\School;
use App\Services\Accounting\CreditNotePdf;
use App\Services\Documents\DocumentArchiveStore;
use App\Services\SchoolLogo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Models\Tenant;

beforeEach(function (): void {
    Storage::fake(SchoolLogo::DISK);
    $this->school = Tenant::current();
    $this->school->update(['registered_name' => 'Original Organisation', 'base_currency' => 'AED', 'currency_display' => 'code']);
    $this->invoice = Invoice::factory()->approved()->create(['number' => 'INV-SOURCE']);
    $this->invoice->contact->update(['name' => 'Original Customer', 'address' => 'Original address']);
    $sourceLine = InvoiceLine::factory()->forInvoice($this->invoice)->create();
    $this->note = CreditNote::query()->create([
        'source_invoice_id' => $this->invoice->id, 'contact_id' => $this->invoice->contact_id,
        'number' => 'CN-001', 'issue_date' => '2026-11-25', 'reason' => 'Partial service credit',
        'receivable_account_id' => ChartOfAccount::factory()->asset()->create()->id,
        'currency_display' => 'code', 'net_centavos' => 100_050, 'tax_centavos' => 5_003, 'total_centavos' => 105_053,
    ]);
    CreditNoteLine::query()->create([
        'credit_note_id' => $this->note->id, 'source_invoice_line_id' => $sourceLine->id,
        'line_number' => 1, 'description' => 'Service adjustment', 'account_id' => $sourceLine->account_id,
        'net_centavos' => 100_050, 'tax_centavos' => 5_003, 'total_centavos' => 105_053, 'snapshot' => [],
    ]);
    $this->pdf = app(CreditNotePdf::class);
    $this->archives = app(DocumentArchiveStore::class);
});

it('freezes issued branding customer source and exact currency amounts', function (): void {
    $logos = app(SchoolLogo::class);
    $oldLogo = $logos->store($this->school, UploadedFile::fake()->image('original.png'));
    $this->school->update(['logo_path' => $oldLogo]);
    $this->note->update(['status' => CreditNote::STATUS_APPROVED]);
    $this->pdf->captureIssued($this->note);
    $original = $this->pdf->bytes($this->note);
    $archive = $this->archives->find($this->note);
    expect($original)->toStartWith('%PDF')
        ->and($archive->document_type)->toBe('credit_note')
        ->and($archive->html)->toContain('Original Customer', 'Original address', 'INV-SOURCE', 'AED 1,050.53', 'Service adjustment')
        ->not->toContain('/pay/', 'Pay now')
        ->and($archive->reconstructed)->toBeFalse();

    $this->school->update(['registered_name' => 'New Organisation', 'currency_display' => 'hidden', 'logo_path' => $logos->store($this->school, UploadedFile::fake()->image('new.png'))]);
    $this->invoice->contact->update(['name' => 'Changed customer', 'address' => 'New address']);
    expect($this->pdf->bytes($this->note))->toBe($original)
        ->and($this->pdf->metadata($this->note)['school_name'])->toBe('Original Organisation')
        ->and($this->pdf->metadata($this->note)['currency_display'])->toBe('code');
    Storage::disk(SchoolLogo::DISK)->assertExists($oldLogo);
});

it('renders current draft settings without archiving and names hidden currency', function (): void {
    expect($this->pdf->bytes($this->note))->toStartWith('%PDF');
    $this->school->update(['registered_name' => 'New Organisation', 'currency_display' => 'hidden']);
    $data = $this->pdf->metadata($this->note);
    $html = view('credit-notes.pdf', ['note' => $this->note->load(['contact', 'lines']), 'school' => $this->school, 'logo' => null, 'documentNotice' => null, 'document' => $data])->render();
    expect($html)->toContain('DRAFT', 'New Organisation', 'Currency: AED', '1,050.53')->not->toContain('AED 1,050.53')
        ->and($this->pdf->filename($this->note))->toBe('credit-note-CN-001-draft.pdf')
        ->and(DocumentArchive::query()->count())->toBe(0);
    expect(fn () => $this->pdf->captureIssued($this->note))->toThrow(DomainException::class);
});

it('keeps the archived original when a voided derivative is downloaded', function (): void {
    $this->note->update(['status' => CreditNote::STATUS_APPROVED]);
    $this->pdf->captureIssued($this->note);
    $archive = $this->archives->find($this->note);
    $original = $this->pdf->bytes($this->note);
    $staleApproved = $this->note->fresh();
    $this->note->update(['status' => CreditNote::STATUS_VOIDED, 'void_date' => today()]);
    expect($this->pdf->bytes($this->note))->not->toBe($original)
        ->and($this->archives->bytes($archive->fresh()))->toBe($original);
    expect(fn () => $this->pdf->captureIssued($staleApproved))->toThrow(DomainException::class);
});

it('identifies legacy reconstruction and never rewrites it', function (): void {
    $this->note->update(['status' => CreditNote::STATUS_APPROVED]);
    expect($this->pdf->metadata($this->note)['number'])->toBe('CN-001')
        ->and(DocumentArchive::query()->count())->toBe(0);
    $bytes = $this->pdf->bytes($this->note);
    $archive = $this->archives->find($this->note);
    expect($archive->reconstructed)->toBeTrue()->and($archive->html)->toContain('Reconstructed copy');
    $this->school->update(['registered_name' => 'Later Name']);
    expect($this->pdf->bytes($this->note))->toBe($bytes);
});

it('rejects foreign and missing tenant contexts for document operations', function (): void {
    School::factory()->create()->makeCurrent();
    expect(fn () => $this->pdf->bytes($this->note))->toThrow(DomainException::class)
        ->and(fn () => $this->pdf->metadata($this->note))->toThrow(DomainException::class)
        ->and(fn () => $this->pdf->captureIssued($this->note))->toThrow(DomainException::class);
    Tenant::forgetCurrent();
    expect(fn () => $this->pdf->bytes($this->note))->toThrow(DomainException::class);
});

it('refuses a stored source invoice from another tenant', function (): void {
    $other = School::factory()->create();
    $foreign = $other->execute(fn () => Invoice::factory()->approved()->create());
    DB::table('pas_credit_notes')->where('id', $this->note->id)->update(['source_invoice_id' => $foreign->id]);
    expect(fn () => $this->pdf->bytes($this->note))->toThrow(DomainException::class);
});

it('downloads a safely named PDF response', function (): void {
    $this->note->update(['number' => 'CN/2026 001']);
    $response = $this->pdf->download($this->note);
    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('credit-note-CN-2026-001-draft.pdf')
        ->and($response->getContent())->toStartWith('%PDF');
});

it('rolls the archive back with approval data when its transaction fails', function (): void {
    try {
        DB::transaction(function (): void {
            $this->note->update(['status' => CreditNote::STATUS_APPROVED]);
            $this->pdf->captureIssued($this->note);
            throw new RuntimeException('Rollback approval');
        });
    } catch (RuntimeException) {
    }
    expect($this->note->fresh()->status)->toBe(CreditNote::STATUS_DRAFT)
        ->and(DocumentArchive::query()->count())->toBe(0);
});
