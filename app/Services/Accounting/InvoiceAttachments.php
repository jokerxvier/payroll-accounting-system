<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceAttachment;
use App\Models\Pas\School;
use App\Rules\BillAttachmentBatch;
use App\Rules\BillAttachmentFile;
use App\Services\OrganisationCurrency;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Throwable;

final class InvoiceAttachments
{
    public const DISK = 'local';

    public const MAX_FILES = 10;

    public const MAX_SIZE_KB = 10240;

    public const MAX_BATCH_KB = 20480;

    /** @return array<string, array<int, mixed>> */
    public static function rules(bool $required = false): array
    {
        return [
            'attachments' => [$required ? 'required' : 'sometimes', 'array', 'max:'.self::MAX_FILES, new BillAttachmentBatch],
            'attachments.*' => ['required', 'file', 'max:'.self::MAX_SIZE_KB, new BillAttachmentFile],
        ];
    }

    /** @return array{max_files:int,max_size_kb:int,max_batch_kb:int,accepted_types:list<string>} */
    public static function limits(): array
    {
        return ['max_files' => self::MAX_FILES, 'max_size_kb' => self::MAX_SIZE_KB, 'max_batch_kb' => self::MAX_BATCH_KB, 'accepted_types' => array_keys(BillAttachmentFile::MIME_EXTENSIONS)];
    }

    /** @param array<int, UploadedFile> $files */
    public function store(Invoice $invoice, array $files, int $actorUserId): void
    {
        if ($files === []) {
            return;
        }
        Validator::make(['attachments' => $files], self::rules(true))->validate();
        $write = function () use ($invoice, $files, $actorUserId): void {
            $this->assertSchool($invoice);
            OrganisationCurrency::lock($invoice->school_id);
            $invoice = Invoice::query()->where('school_id', $invoice->school_id)->lockForUpdate()->findOrFail($invoice->id);
            if (! $invoice->isPurchase() || $invoice->isVoided()) {
                throw ValidationException::withMessages(['attachments' => 'Files can only be added to a non-voided bill.']);
            }
            $existingIds = $invoice->attachments()->lockForUpdate()->pluck('id')->all();
            $count = count($existingIds);
            if ($count + count($files) > self::MAX_FILES) {
                throw ValidationException::withMessages(['attachments' => 'A bill can have at most 10 attachments.']);
            }
            foreach ($files as $file) {
                $mime = (string) $file->getMimeType();
                $extension = BillAttachmentFile::MIME_EXTENSIONS[$mime][0];
                $directory = sprintf('schools/%d/bills/%d', $invoice->school_id, $invoice->id);
                $filename = Str::uuid().'.'.$extension;
                $path = $directory.'/'.$filename;
                // Register before writing so partial files and later failures
                // in the surrounding bill transaction are cleaned as well.
                DB::afterRollBack(fn () => $this->deleteFile($path));
                try {
                    $stored = $file->storeAs($directory, $filename, ['disk' => self::DISK, 'visibility' => 'private']);
                } catch (FilesystemException $e) {
                    report($e);
                    throw ValidationException::withMessages(['attachments' => 'The file could not be saved. Please try again.']);
                }
                if ($stored === false) {
                    throw ValidationException::withMessages(['attachments' => 'The file could not be saved. Please try again.']);
                }
                InvoiceAttachment::create([
                    'school_id' => $invoice->school_id, 'invoice_id' => $invoice->id,
                    'path' => $path, 'name' => $this->safeName($file->getClientOriginalName()),
                    'mime_type' => $mime, 'size' => (int) $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()), 'uploaded_by_user_id' => $actorUserId,
                ]);
            }
        };
        if (DB::transactionLevel() > 0) {
            $write();
        } else {
            DB::transaction($write);
        }
    }

    public function remove(Invoice $invoice, InvoiceAttachment $attachment): void
    {
        $this->assertAssociation($invoice, $attachment);
        DB::transaction(function () use ($invoice, $attachment): void {
            OrganisationCurrency::lock($invoice->school_id);
            $current = Invoice::query()->where('school_id', $invoice->school_id)->lockForUpdate()->findOrFail($invoice->id);
            if (! $current->isDraft()) {
                throw new DomainException('Attachments on an issued bill are retained as supporting evidence.');
            }
            $file = $current->attachments()->lockForUpdate()->findOrFail($attachment->id);
            $file->delete();
        });
    }

    public function assertSchool(Invoice $invoice): void
    {
        abort_unless(School::current()?->id === $invoice->school_id, 404);
    }

    public function assertAssociation(Invoice $invoice, InvoiceAttachment $attachment): void
    {
        $this->assertSchool($invoice);
        abort_unless($invoice->isPurchase() && $attachment->school_id === $invoice->school_id && $attachment->invoice_id === $invoice->id, 404);
        $prefix = sprintf('schools/%d/bills/%d/', $invoice->school_id, $invoice->id);
        abort_unless(str_starts_with($attachment->path, $prefix)
            && preg_match('/^[a-f0-9-]+\.(pdf|jpg|png|webp)$/D', substr($attachment->path, strlen($prefix))) === 1, 404);
    }

    /** @return list<array<string, mixed>> */
    public function items(Invoice $invoice): array
    {
        $invoice->loadMissing('attachments');

        return array_values($invoice->attachments->map(function (InvoiceAttachment $attachment) use ($invoice): array {
            $attachment->setRelation('invoice', $invoice);

            return ['id' => $attachment->id, 'name' => $attachment->name, 'mime_type' => $attachment->mime_type,
                'size' => $attachment->size, 'created_at' => $attachment->created_at?->toIso8601String(),
                'can' => ['delete' => $invoice->isPurchase() && $invoice->isDraft() && Gate::allows('delete', $attachment)]];
        })->all());
    }

    public function deleteFile(string $path): void
    {
        try {
            if (! Storage::disk(self::DISK)->delete($path)) {
                report(new RuntimeException('A private bill attachment could not be removed from storage.'));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1f\x7f]/u', '', $name) ?? 'attachment';

        return Str::limit(trim($name), 240, '') ?: 'attachment';
    }
}
