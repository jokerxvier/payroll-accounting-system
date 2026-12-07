<?php

declare(strict_types=1);

use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\CreateInvoiceDraft;
use App\Actions\Accounting\VoidInvoice;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\AuditLog;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceAttachment;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\InvoiceAttachments;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('local');
    Storage::fake('public');
    $this->seed(AccountingCatalogSeeder::class);
    AccountingPeriod::factory()->create(['code' => 'FILES-2026-11', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->actor->syncRoles(['accountant']);
    $this->actingAs($this->actor);
    $this->supplier = Contact::factory()->supplier()->create(['name' => 'Demo Supply Shop']);
    $this->expense = ChartOfAccount::query()->where('type', 'expense')->firstOrFail();
});

function attachmentPdf(string $name = 'supplier-bill.pdf'): UploadedFile
{
    static $bytes;
    $bytes ??= Pdf::loadHTML('<html><body><h1>Supplier invoice</h1><p>Fictional demo bill 1,000.00</p></body></html>')->output();

    return UploadedFile::fake()->createWithContent($name, $bytes);
}

/** @return array<string, mixed> */
function attachmentBillPayload(array $extra = []): array
{
    return array_replace([
        'type' => 'purchase', 'contact_id' => test()->supplier->id, 'issue_date' => '2026-11-10', 'due_date' => '2026-11-17',
        'reference' => 'SUPPLIER-001', 'is_vat_inclusive' => false, 'notes' => null, 'terms' => null,
        'lines' => [['description' => 'School supplies', 'quantity' => '1', 'unit_price_centavos' => 100_000,
            'account_id' => test()->expense->id, 'tax_rate_id' => null]],
    ], $extra);
}

function attachmentBill(bool $approved = false): Invoice
{
    $data = attachmentBillPayload();
    $bill = app(CreateInvoiceDraft::class)->execute($data, $data['lines']);

    return $approved ? app(ApproveInvoice::class)->execute($bill, test()->actor->id) : $bill;
}

function attachToBill(Invoice $bill, ?UploadedFile $file = null): InvoiceAttachment
{
    DB::transaction(fn () => app(InvoiceAttachments::class)->store($bill, [$file ?? attachmentPdf()], test()->actor->id));

    return $bill->attachments()->latest('id')->firstOrFail();
}

it('creates a bill with private PDF and image attachments without changing its totals', function (): void {
    $this->post(route('admin.invoices.store'), attachmentBillPayload(['attachments' => [attachmentPdf(), UploadedFile::fake()->image('scan.png')]]))
        ->assertRedirect()->assertSessionHasNoErrors();
    $bill = Invoice::query()->firstOrFail();
    expect($bill->total_centavos)->toBe(100_000)->and($bill->status)->toBe('draft')->and($bill->attachments()->count())->toBe(2)
        ->and(JournalEntry::query()->count())->toBe(0);
    $attachment = $bill->attachments()->firstOrFail();
    Storage::disk('local')->assertExists($attachment->path);
    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and($attachment->path)->toStartWith("schools/{$bill->school_id}/bills/{$bill->id}/")
        ->and($attachment->sha256)->toBe(hash('sha256', Storage::disk('local')->get($attachment->path)))
        ->and($attachment->uploaded_by_user_id)->toBe($this->actor->id);
    $this->get(route('admin.invoices.show', $bill))->assertInertia(fn (Assert $page) => $page
        ->where('invoice.attachments.0.name', 'supplier-bill.pdf')->where('invoice.attachments.0.can.delete', true)
        ->missing('invoice.attachments.0.path')->where('invoice.can.upload_attachments', true)
        ->where('invoice.attachment_limits.max_batch_kb', 20480));
    expect(AuditLog::query()->where('auditable_type', InvoiceAttachment::class)->where('action', 'created')->count())->toBe(2);
});

it('accepts supported images after checking the contents', function (string $extension, string $mime): void {
    $bill = attachmentBill();
    $this->post(route('admin.invoices.attachments.store', $bill), ['attachments' => [UploadedFile::fake()->image('bill.'.$extension)]])->assertSessionHasNoErrors();
    expect($bill->attachments()->firstOrFail()->mime_type)->toBe($mime);
})->with([['jpg', 'image/jpeg'], ['jpeg', 'image/jpeg'], ['png', 'image/png'], ['webp', 'image/webp']]);

it('updates a bill with a method-spoofed multipart upload', function (): void {
    $bill = attachmentBill();
    $first = attachToBill($bill);
    $this->post(route('admin.invoices.update', $bill), attachmentBillPayload([
        '_method' => 'PUT', 'reference' => 'UPDATED', 'attachments' => [attachmentPdf('receipt.pdf')],
    ]))->assertSessionHasNoErrors();
    expect($bill->refresh()->reference)->toBe('UPDATED')->and($bill->attachments()->count())->toBe(2);
    Storage::disk('local')->assertExists($first->path);
});

it('streams files through authenticated routes with private safe headers', function (): void {
    $bill = attachmentBill();
    $file = attachToBill($bill);
    $response = $this->get(route('admin.invoices.attachments.show', [$bill, $file]));
    $response->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline;')
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and($response->streamedContent())->toBe(Storage::disk('local')->get($file->path));
    $this->get(route('admin.invoices.attachments.download', [$bill, $file]))->assertOk()->assertDownload('supplier-bill.pdf');
    $this->get('/storage/'.$file->path)->assertForbidden();
    auth()->logout();
    $this->get(route('admin.invoices.attachments.show', [$bill, $file]))->assertRedirect();
    $this->get('/storage/'.$file->path)->assertForbidden();
});

it('strips directory and control characters from the retained download name', function (): void {
    $bill = attachmentBill();
    $file = attachToBill($bill, attachmentPdf("../folder/evil\r\nX-Test: yes.pdf"));
    expect($file->name)->not->toContain('..')->not->toContain('/')
        ->not->toContain("\r")->not->toContain("\n");
    $this->get(route('admin.invoices.attachments.download', [$bill, $file]))->assertOk()->assertHeaderMissing('X-Test');
});

it('rejects dangerous or misleading file contents', function (string $name, string $contents): void {
    $bill = attachmentBill();
    $this->post(route('admin.invoices.attachments.store', $bill), ['attachments' => [UploadedFile::fake()->createWithContent($name, $contents)]])
        ->assertSessionHasErrors('attachments.0');
    expect($bill->attachments()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    ['scan.pdf', '<html><script>alert(1)</script></html>'],
    ['bill.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    ['bill.pdf', "%PDF-1.7\ntruncated"],
    ['bill.png', "%PDF-1.7\n%%EOF"],
    ['bill.php', "%PDF-1.7\n%%EOF"],
    ['bill.jpg', 'not an image'],
]);

it('rejects oversized individual uploads and oversized batches', function (bool $batch): void {
    $bill = attachmentBill();
    $files = $batch
        ? [attachmentPdf('a.pdf')->size(8000), attachmentPdf('b.pdf')->size(8000), attachmentPdf('c.pdf')->size(8000)]
        : [attachmentPdf()->size(10241)];
    $this->post(route('admin.invoices.attachments.store', $bill), ['attachments' => $files])->assertSessionHasErrors($batch ? 'attachments' : 'attachments.0');
    expect(InvoiceAttachment::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([false, true]);

it('enforces the combined stored attachment limit using current locked rows', function (): void {
    $bill = attachmentBill();
    DB::transaction(fn () => app(InvoiceAttachments::class)->store($bill, array_map(fn ($i) => attachmentPdf("bill-{$i}.pdf"), range(1, 10)), $this->actor->id));
    $this->post(route('admin.invoices.attachments.store', $bill), ['attachments' => [attachmentPdf()]])->assertSessionHasErrors('attachments');
    expect($bill->attachments()->count())->toBe(10)->and(count(Storage::disk('local')->allFiles()))->toBe(10);
});

it('refuses sales invoice uploads through standalone create and edit paths', function (): void {
    $this->supplier->update(['is_customer' => true]);
    $data = attachmentBillPayload(['type' => 'sales']);
    $invoice = app(CreateInvoiceDraft::class)->execute($data, $data['lines']);
    $files = ['attachments' => [attachmentPdf()]];
    $this->post(route('admin.invoices.attachments.store', $invoice), $files)->assertForbidden();
    $this->post(route('admin.invoices.store'), array_merge($data, $files))->assertSessionHasErrors('attachments');
    $this->put(route('admin.invoices.update', $invoice), array_merge($data, $files))->assertSessionHasErrors('attachments');
    $this->put(route('admin.invoices.update', $invoice), array_merge($data, $files, ['type' => 'purchase']))->assertSessionHasErrors('attachments');
    expect(InvoiceAttachment::query()->count())->toBe(0);
});

it('allows read-only users to read but not upload or remove attachments', function (string $role): void {
    $bill = attachmentBill();
    $file = attachToBill($bill);
    $this->actor->syncRoles([$role]);
    $this->get(route('admin.invoices.attachments.show', [$bill, $file]))->assertOk();
    $this->post(route('admin.invoices.attachments.store', $bill), ['attachments' => [attachmentPdf()]])->assertForbidden();
    $this->delete(route('admin.invoices.attachments.destroy', [$bill, $file]))->assertForbidden();
})->with(['auditor']);

it('refuses unrelated roles for reads and writes', function (string $role): void {
    $bill = attachmentBill();
    $file = attachToBill($bill);
    $this->actor->syncRoles([$role]);
    $this->get(route('admin.invoices.attachments.show', [$bill, $file]))->assertForbidden();
    $this->get(route('admin.invoices.attachments.download', [$bill, $file]))->assertForbidden();
    $this->post(route('admin.invoices.attachments.store', $bill), ['attachments' => [attachmentPdf()]])->assertForbidden();
    $this->delete(route('admin.invoices.attachments.destroy', [$bill, $file]))->assertForbidden();
})->with(['hr', 'employee']);

it('refuses attaching or reading a file through another bill even for platform admins', function (): void {
    $bill = attachmentBill();
    $other = attachmentBill();
    $file = attachToBill($bill);
    $this->actor->syncRoles(['platform-admin']);
    $this->get(route('admin.invoices.attachments.show', [$other, $file]))->assertNotFound();
    $this->get(route('admin.invoices.attachments.download', [$other, $file]))->assertNotFound();
    $this->delete(route('admin.invoices.attachments.destroy', [$other, $file]))->assertNotFound();
    Storage::disk('local')->assertExists($file->path);
});

it('rejects foreign school IDs and missing tenant context', function (): void {
    $bill = attachmentBill();
    $file = attachToBill($bill);
    $school = School::current();
    $other = School::factory()->create();
    $foreign = $other->execute(fn () => Invoice::factory()->purchase()->create());
    $school->makeCurrent();
    $this->actor->syncRoles(['platform-admin']);
    $this->post(route('admin.invoices.attachments.store', $foreign), ['attachments' => [attachmentPdf()]])->assertNotFound();
    $this->get(route('admin.invoices.attachments.show', [$foreign, $file]))->assertNotFound();
    $other->makeCurrent();
    expect(fn () => app(InvoiceAttachments::class)->store($bill, [attachmentPdf()], $this->actor->id))->toThrow(NotFoundHttpException::class);
    School::forgetCurrent();
    expect(fn () => app(InvoiceAttachments::class)->assertAssociation($bill, $file))->toThrow(NotFoundHttpException::class);
});

it('permits adding supporting evidence after approval without changing financial history', function (): void {
    $bill = attachmentBill(true);
    $before = $bill->fresh()->getRawOriginal();
    $journal = $bill->journalEntry->getRawOriginal();
    $lines = $bill->lines()->get()->toArray();
    $this->post(route('admin.invoices.attachments.store', $bill), ['attachments' => [attachmentPdf()]])->assertSessionHasNoErrors();
    expect($bill->fresh()->getRawOriginal())->toBe($before)->and($bill->fresh()->journalEntry->getRawOriginal())->toBe($journal)
        ->and($bill->lines()->get()->toArray())->toBe($lines)->and(JournalEntry::query()->count())->toBe(1);
    $file = $bill->attachments()->firstOrFail();
    $this->actor->syncRoles(['platform-admin']);
    $this->delete(route('admin.invoices.attachments.destroy', [$bill, $file]))->assertForbidden();
    expect(fn () => app(InvoiceAttachments::class)->remove($bill, $file))->toThrow(DomainException::class);
    $this->get(route('admin.invoices.show', $bill))->assertInertia(fn (Assert $page) => $page
        ->where('invoice.attachments.0.can.delete', false)->where('invoice.can.upload_attachments', true));
});

it('retains files on voided bills with read and download access only', function (): void {
    $bill = attachmentBill(true);
    $file = attachToBill($bill);
    app(VoidInvoice::class)->execute($bill, $this->actor->id, 'Cancelled bill', CarbonImmutable::parse('2026-11-20'));
    $this->actor->syncRoles(['platform-admin']);
    $this->get(route('admin.invoices.attachments.show', [$bill, $file]))->assertOk();
    $this->get(route('admin.invoices.attachments.download', [$bill, $file]))->assertOk();
    $this->post(route('admin.invoices.attachments.store', $bill), ['attachments' => [attachmentPdf()]])->assertForbidden();
    $this->delete(route('admin.invoices.attachments.destroy', [$bill, $file]))->assertForbidden();
});

it('removes draft evidence and records its metadata deletion', function (): void {
    $bill = attachmentBill();
    $file = attachToBill($bill);
    $this->delete(route('admin.invoices.attachments.destroy', [$bill, $file]))->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($file->path);
    expect(InvoiceAttachment::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('auditable_type', InvoiceAttachment::class)->where('action', 'deleted')->count())->toBe(1);
});

it('rechecks issued state when handed stale draft models for deletion', function (): void {
    $bill = attachmentBill();
    $file = attachToBill($bill);
    app(ApproveInvoice::class)->execute($bill->fresh(), $this->actor->id);
    expect(fn () => app(InvoiceAttachments::class)->remove($bill, $file))->toThrow(DomainException::class)
        ->and(fn () => $file->delete())->toThrow(DomainException::class);
    Storage::disk('local')->assertExists($file->path);
});

it('keeps an existing file when a surrounding deletion transaction rolls back', function (): void {
    $bill = attachmentBill();
    $file = attachToBill($bill);
    expect(fn () => DB::transaction(function () use ($bill, $file): void {
        app(InvoiceAttachments::class)->remove($bill, $file);
        throw new RuntimeException('Later operation failed');
    }))->toThrow(RuntimeException::class);
    expect(InvoiceAttachment::query()->whereKey($file->id)->exists())->toBeTrue();
    Storage::disk('local')->assertExists($file->path);
});

it('deletes attachment rows and private files when a draft bill is deleted', function (): void {
    $bill = attachmentBill();
    $file = attachToBill($bill);
    $this->delete(route('admin.invoices.destroy', $bill))->assertSessionHasNoErrors();
    expect(InvoiceAttachment::query()->count())->toBe(0)->and(Invoice::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($file->path);
});

it('prevents a bill with files from being changed into a sales invoice', function (): void {
    $bill = attachmentBill();
    attachToBill($bill);
    $this->supplier->update(['is_customer' => true]);
    $this->put(route('admin.invoices.update', $bill), attachmentBillPayload(['type' => 'sales']))->assertSessionHasErrors('type');
    expect(fn () => $bill->forceFill(['type' => 'sales'])->save())->toThrow(DomainException::class);
    expect($bill->fresh()->type)->toBe('purchase');
});

it('cleans all new files when a later database operation rolls back', function (): void {
    $bill = attachmentBill();
    expect(fn () => DB::transaction(function () use ($bill): void {
        app(InvoiceAttachments::class)->store($bill, [attachmentPdf('first.pdf'), attachmentPdf('second.pdf')], $this->actor->id);
        throw new RuntimeException('Later operation failed');
    }))->toThrow(RuntimeException::class);
    expect(InvoiceAttachment::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('cleans files written before a metadata insertion failure', function (): void {
    $bill = attachmentBill();
    InvoiceAttachment::creating(function (InvoiceAttachment $file): void {
        if ($file->name === 'fail.pdf') {
            throw new RuntimeException('Metadata failed');
        }
    });
    expect(fn () => DB::transaction(fn () => app(InvoiceAttachments::class)->store($bill, [attachmentPdf('first.pdf'), attachmentPdf('fail.pdf')], $this->actor->id)))
        ->toThrow(RuntimeException::class);
    expect(InvoiceAttachment::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('cleans partial files and rolls back bill creation when storage returns false', function (): void {
    $real = Storage::disk('local');
    $proxy = Mockery::mock($real);
    $written = 0;
    $proxy->shouldReceive('putFileAs')->andReturnUsing(function ($path, $file, $name, $options) use ($real, &$written) {
        $stored = $real->putFileAs($path, $file, $name, $options);

        return ++$written === 2 ? false : $stored;
    });
    Storage::partialMock()->shouldReceive('disk')->with('local')->andReturn($proxy);
    $this->post(route('admin.invoices.store'), attachmentBillPayload(['attachments' => [attachmentPdf('one.pdf'), attachmentPdf('two.pdf')]]))
        ->assertSessionHasErrors('attachments');
    expect(Invoice::query()->count())->toBe(0)->and(InvoiceAttachment::query()->count())->toBe(0)->and($real->allFiles())->toBe([]);
});

it('restores bill details and existing evidence when an update upload fails', function (): void {
    $bill = attachmentBill();
    $existing = attachToBill($bill);
    $before = $bill->fresh()->getRawOriginal();
    $lines = $bill->lines()->get()->toArray();
    $real = Storage::disk('local');
    $oldBytes = $real->get($existing->path);
    $proxy = Mockery::mock($real);
    $proxy->shouldReceive('putFileAs')->andReturnUsing(function ($path, $file, $name, $options) use ($real) {
        $real->putFileAs($path, $file, $name, $options);

        return false;
    });
    Storage::partialMock()->shouldReceive('disk')->with('local')->andReturn($proxy);
    $payload = attachmentBillPayload(['reference' => 'Should roll back', 'attachments' => [attachmentPdf('new.pdf')]]);
    $payload['lines'][0]['unit_price_centavos'] = 155_025;
    $this->put(route('admin.invoices.update', $bill), $payload)->assertSessionHasErrors('attachments');

    expect($bill->fresh()->getRawOriginal())->toBe($before)->and($bill->lines()->get()->toArray())->toBe($lines)
        ->and($bill->attachments()->count())->toBe(1)->and($real->get($existing->path))->toBe($oldBytes)
        ->and($real->allFiles())->toBe([$existing->path]);
});
