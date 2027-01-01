<?php

declare(strict_types=1);

use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceAttachment;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\JournalEntryLine;
use App\Models\User;
use App\Services\Accounting\InvoiceAttachments;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Pest\Browser\Playwright\Playwright;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pest's LaravelHttpServer currently discards multipart parameters and files
 * (its Request::create call contains "@TODO files"). Decode the real browser
 * payload in this test only; the application still runs its normal request,
 * authorization, validation, storage and transaction paths.
 */
final class BillAttachmentBrowserMultipart
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $this->handleMultipart($request, $next);
        if (! $response instanceof StreamedResponse) {
            return $response;
        }

        // The same Pest bridge trims streamed binary bytes but retains the
        // original Content-Length. Preserve the actual response for previews.
        ob_start();
        try {
            $response->sendContent();
            $content = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return new Response($content, $response->getStatusCode(), $response->headers->all());
    }

    private function handleMultipart(Request $request, Closure $next): Response
    {
        $contentType = $request->header('Content-Type', '');
        if (! str_starts_with($contentType, 'multipart/form-data') || $request->files->count() > 0
            || ! preg_match('/boundary=(?:"([^"]+)"|([^;\s]+))/', $contentType, $match)) {
            return $next($request);
        }

        $boundary = $match[1] !== '' ? $match[1] : $match[2];
        $fields = [];
        $files = [];
        $temporaryPaths = [];

        try {
            foreach (explode('--'.$boundary, $request->getContent()) as $part) {
                if (! str_starts_with($part, "\r\n")) {
                    continue;
                }
                [$headers, $body] = explode("\r\n\r\n", substr($part, 2, -2), 2);
                if (! preg_match('/Content-Disposition: form-data; name="([^"]+)"/i', $headers, $field)) {
                    continue;
                }
                if (! preg_match('/; filename="([^"]*)"/i', $headers, $filename)) {
                    $fields[] = rawurlencode($field[1]).'='.rawurlencode($body);

                    continue;
                }

                if (! preg_match('/^attachments\[(\d+)\]$/', $field[1], $index)) {
                    throw new RuntimeException('Unexpected file field in bill attachment browser test.');
                }
                preg_match('/Content-Type: ([^\r\n]+)/i', $headers, $mime);
                $relativePath = 'browser-multipart/'.Str::uuid();
                Storage::disk('local')->put($relativePath, $body);
                $temporaryPaths[] = $relativePath;
                $files[(int) $index[1]] = new UploadedFile(
                    Storage::disk('local')->path($relativePath),
                    $filename[1],
                    $mime[1] ?? null,
                    UPLOAD_ERR_OK,
                    true,
                );
            }

            parse_str(implode('&', $fields), $parameters);
            $request->request->replace($parameters);
            $request->files->replace(['attachments' => $files]);
            if (isset($parameters['_method'])) {
                $request->setMethod(strtoupper($parameters['_method']));
            }

            return $next($request);
        } finally {
            Storage::disk('local')->delete($temporaryPaths);
        }
    }
}

beforeEach(function (): void {
    useLmsSqliteMirror();
    Mail::fake();
    Storage::fake('local');
    Storage::fake('public');
    app(Kernel::class)->prependMiddleware(BillAttachmentBrowserMultipart::class);
    $this->seed(AccountingCatalogSeeder::class);
    // The new bill form dates a bill from the browser's own clock, which
    // travelTo() cannot move. Keep the server on real time as well, and open a
    // period around today, so approval works whatever day the suite runs.
    AccountingPeriod::factory()->create([
        'code' => 'ATTACHMENTS',
        'start_date' => CarbonImmutable::today()->subYear(),
        'end_date' => CarbonImmutable::today()->addYear(),
    ]);
    $actor = User::factory()->withoutLmsMirror()->create();
    $actor->syncRoles(['accountant']);
    $this->actingAs($actor);
    $this->supplier = Contact::factory()->supplier()->create(['name' => 'Demo Office Supplies']);

    $pdf = Pdf::loadHTML('<p>Fictional supplier invoice for office supplies.</p>')->output();
    $png = UploadedFile::fake()->image('delivery-note.png', 32, 32);
    foreach (['supplier-invoice.pdf', 'supporting-receipt.pdf'] as $name) {
        Storage::disk('local')->put('browser-fixtures/'.$name, $pdf);
    }
    Storage::disk('local')->put('browser-fixtures/delivery-note.png', file_get_contents($png->getRealPath()));
    $this->pdfPath = Storage::disk('local')->path('browser-fixtures/supplier-invoice.pdf');
    $this->imagePath = Storage::disk('local')->path('browser-fixtures/delivery-note.png');
    $this->supportPath = Storage::disk('local')->path('browser-fixtures/supporting-receipt.pdf');
});

it('uploads private supplier documents through bill creation editing and the issued bill detail', function (): void {
    $page = visit('/admin/invoices/create?type=purchase&contact_id='.$this->supplier->id);
    $page->resize(1440, 1100)
        ->assertSee('New bill')
        ->assertSee('Demo Office Supplies')
        ->fill('#reference', 'SUPPLIER-DOCUMENT-DEMO')
        ->fill('[aria-label="Line 1 description"]', 'Office supplies')
        ->fill('[aria-label="Line 1 unit price"]', '1000')
        ->click('[aria-label="Line 1 account"]')
        ->click('[role="option"]:has-text("5220 · Office Supplies")')
        ->assertSee('Supplier documents')
        ->attach('#bill-attachments', $this->pdfPath)
        ->assertSee('supplier-invoice.pdf')
        ->click('Save draft bill')
        ->assertVisible('a[aria-label="View supplier-invoice.pdf"]')
        ->assertVisible('a[aria-label="Download supplier-invoice.pdf"]')
        ->assertNoJavaScriptErrors();

    $bill = Invoice::query()->where('reference', 'SUPPLIER-DOCUMENT-DEMO')->sole();
    $billUrl = '/admin/invoices/'.$bill->id;
    expect($bill->status)->toBe(Invoice::STATUS_DRAFT)
        ->and($bill->total_centavos)->toBe(100_000)
        ->and($bill->attachments()->count())->toBe(1);

    $page->assertPathIs($billUrl)
        ->click('Edit draft')
        ->assertPathIs($billUrl.'/edit')
        ->assertSee('Edit draft bill')
        ->assertVisible('a[aria-label="View supplier-invoice.pdf"]')
        ->attach('#bill-attachments', $this->imagePath)
        ->assertSee('delivery-note.png')
        ->click('Save draft')
        ->assertPathIs($billUrl)
        ->assertVisible('a[aria-label="View delivery-note.png"]')
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('Array.from(document.querySelectorAll("[data-slot=card]")).every(card => card.getBoundingClientRect().right <= window.innerWidth)')
        ->screenshot(filename: 'bill-attachments-mobile')
        ->click('button[aria-label="Remove delivery-note.png"]')
        ->assertSee('Remove attachment?')
        ->click('Cancel')
        ->assertVisible('a[aria-label="View delivery-note.png"]');

    expect($bill->attachments()->count())->toBe(2);

    $page->click('button[aria-label="Remove delivery-note.png"]')
        ->click('Remove attachment')
        ->assertDontSee('delivery-note.png')
        ->resize(1440, 1100)
        ->attach('#bill-attachments', $this->imagePath)
        ->click('Upload files')
        ->assertVisible('a[aria-label="View delivery-note.png"]')
        ->click('Approve')
        ->click('Approve and post')
        ->assertSee('Approved')
        ->assertNotPresent('button[aria-label="Remove supplier-invoice.pdf"]')
        ->assertNotPresent('button[aria-label="Remove delivery-note.png"]');

    $before = $bill->fresh()->getRawOriginal();
    $linesBefore = $bill->lines()->orderBy('id')->get()->toArray();
    $journalsBefore = JournalEntry::query()->orderBy('id')->get()->toArray();
    $journalLinesBefore = JournalEntryLine::query()->orderBy('id')->get()->toArray();

    $page->attach('#bill-attachments', $this->supportPath)
        ->click('Upload files')
        ->assertVisible('a[aria-label="View supporting-receipt.pdf"]')
        ->assertVisible('a[aria-label="Download supporting-receipt.pdf"]')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'bill-attachments-issued-desktop');

    expect($bill->fresh()->getRawOriginal())->toBe($before)
        ->and($bill->lines()->orderBy('id')->get()->toArray())->toBe($linesBefore)
        ->and(JournalEntry::query()->orderBy('id')->get()->toArray())->toBe($journalsBefore)
        ->and(JournalEntryLine::query()->orderBy('id')->get()->toArray())->toBe($journalLinesBefore)
        ->and($bill->attachments()->count())->toBe(3)
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    $page->click('Void')
        ->fill('#void_reason', 'Cancel fictional supplier bill')
        ->click('Void document')
        ->assertSee('Voided')
        ->assertVisible('a[aria-label="View supplier-invoice.pdf"]')
        ->assertVisible('a[aria-label="Download supplier-invoice.pdf"]')
        ->assertNotPresent('#bill-attachments')
        ->assertNotPresent('button[aria-label="Remove supplier-invoice.pdf"]')
        ->assertNoJavaScriptErrors();

    expect($bill->fresh()->status)->toBe(Invoice::STATUS_VOIDED)
        ->and($bill->attachments()->count())->toBe(3);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('renders supplier images and retrieves the original PDF through authenticated links', function (): void {
    $bill = Invoice::factory()->purchase()->create(['contact_id' => $this->supplier->id]);
    DB::transaction(fn () => app(InvoiceAttachments::class)->store($bill, [
        new UploadedFile($this->pdfPath, 'supplier-invoice.pdf', 'application/pdf', UPLOAD_ERR_OK, true),
        new UploadedFile($this->imagePath, 'delivery-note.png', 'image/png', UPLOAD_ERR_OK, true),
    ], (int) auth()->id()));
    $image = $bill->attachments()->where('mime_type', 'image/png')->sole();
    $pdf = $bill->attachments()->where('mime_type', 'application/pdf')->sole();
    $detail = visit('/admin/invoices/'.$bill->id);
    $detail->assertSee('Supplier documents');
    foreach (['View' => 'inline;', 'Download' => 'attachment;'] as $action => $disposition) {
        $selector = json_encode('a[aria-label="'.$action.' supplier-invoice.pdf"]', JSON_THROW_ON_ERROR);
        $response = $detail->script(<<<JS
            (async () => {
                const response = await fetch(document.querySelector({$selector}).href);
                const bytes = await response.arrayBuffer();
                const digest = await crypto.subtle.digest('SHA-256', bytes);
                return {
                    status: response.status,
                    mime: response.headers.get('Content-Type'),
                    disposition: response.headers.get('Content-Disposition'),
                    hash: Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('')
                };
            })()
            JS);
        expect($response['status'])->toBe(200)
            ->and($response['mime'])->toBe('application/pdf')
            ->and($response['disposition'])->toStartWith($disposition)
            ->and($response['hash'])->toBe($pdf->sha256);
    }
    $imagePage = visit('/admin/invoices/'.$bill->id.'/attachments/'.$image->id);
    $imagePage->assertScript('document.images.length === 1 && document.images[0].complete && document.images[0].naturalWidth === 32')
        ->screenshot(filename: 'bill-attachment-image-preview');

    // Chromium's headless shell downloads PDFs. With --headed the native
    // viewer renders under the production CSP; capture it for visual review.
    if (! Playwright::isHeadless()) {
        $pdfPage = visit('/admin/invoices/'.$bill->id.'/attachments/'.$pdf->id);
        $pdfPage->assertScript('document.contentType === "application/pdf"')
            ->wait(2)->screenshot(filename: 'bill-attachment-pdf-preview');
    }
});

it('does not offer supplier attachments on customer invoice forms or details', function (): void {
    $customer = Contact::factory()->customer()->create();
    $invoice = Invoice::factory()->create(['contact_id' => $customer->id]);
    $page = visit('/admin/invoices/create?type=sales');
    $page->assertDontSee('Supplier documents')->assertNotPresent('#bill-attachments')
        ->navigate('/admin/invoices/'.$invoice->id.'/edit')
        ->assertDontSee('Supplier documents')->assertNotPresent('#bill-attachments')
        ->navigate('/admin/invoices/'.$invoice->id)
        ->assertDontSee('Supplier documents')->assertNotPresent('#bill-attachments')
        ->assertNoJavaScriptErrors();
    expect(InvoiceAttachment::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});
