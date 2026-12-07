<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Accounting\InvoiceAttachments;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class BillAttachmentBatch implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }
        $bytes = 0;
        foreach ($value as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $bytes += (int) $file->getSize();
            }
        }
        if ($bytes > InvoiceAttachments::MAX_BATCH_KB * 1024) {
            $fail('Upload at most 20 MB at a time. You can add more files in another upload.');
        }
    }
}
