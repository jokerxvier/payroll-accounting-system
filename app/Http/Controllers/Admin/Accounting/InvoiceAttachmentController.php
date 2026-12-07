<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\UploadInvoiceAttachmentsRequest;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceAttachment;
use App\Services\Accounting\InvoiceAttachments;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class InvoiceAttachmentController extends Controller
{
    public function store(UploadInvoiceAttachmentsRequest $request, Invoice $invoice, InvoiceAttachments $files): RedirectResponse
    {
        DB::transaction(fn () => $files->store($invoice, $request->file('attachments', []), (int) auth()->id()));

        return back()->with('success', 'Bill attachments uploaded.');
    }

    public function show(Invoice $invoice, InvoiceAttachment $attachment, InvoiceAttachments $files): StreamedResponse
    {
        return $this->fileResponse($invoice, $attachment, $files, 'inline');
    }

    public function download(Invoice $invoice, InvoiceAttachment $attachment, InvoiceAttachments $files): StreamedResponse
    {
        return $this->fileResponse($invoice, $attachment, $files, 'attachment');
    }

    public function destroy(Invoice $invoice, InvoiceAttachment $attachment, InvoiceAttachments $files): RedirectResponse
    {
        $files->assertAssociation($invoice, $attachment);
        Gate::authorize('delete', $attachment);
        abort_unless($invoice->isDraft(), 403, 'Attachments on an issued bill are retained.');
        try {
            $files->remove($invoice, $attachment);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['attachments' => $e->getMessage()]);
        }

        return back()->with('success', 'Bill attachment removed.');
    }

    private function fileResponse(Invoice $invoice, InvoiceAttachment $attachment, InvoiceAttachments $files, string $disposition): StreamedResponse
    {
        $files->assertAssociation($invoice, $attachment);
        Gate::authorize('view', $attachment);
        $disk = Storage::disk(InvoiceAttachments::DISK);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ], $disposition);
    }
}
