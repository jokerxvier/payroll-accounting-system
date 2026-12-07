<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class BillAttachmentFile implements ValidationRule
{
    public const MIME_EXTENSIONS = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('Choose a valid PDF, JPEG, PNG or WebP file.');

            return;
        }
        $mime = $value->getMimeType();
        $extension = strtolower($value->getClientOriginalExtension());
        if (! isset(self::MIME_EXTENSIONS[$mime]) || ! in_array($extension, self::MIME_EXTENSIONS[$mime], true)) {
            $fail('Use a PDF, JPEG, PNG or WebP file whose filename matches its contents.');

            return;
        }
        if ($mime === 'application/pdf') {
            $handle = fopen($value->getRealPath(), 'rb');
            if ($handle === false) {
                $fail('The PDF could not be read.');

                return;
            }
            try {
                $header = fread($handle, 8);
                fseek($handle, max(0, (int) $value->getSize() - 2048));
                $tail = stream_get_contents($handle);
                if (! preg_match('/^%PDF-[12]\.[0-9]/', $header ?: '') || ! str_contains($tail ?: '', '%%EOF')) {
                    $fail('The file is not a complete PDF document.');
                }
            } finally {
                fclose($handle);
            }
        } else {
            $image = @getimagesize($value->getRealPath());
            if ($image === false || $image['mime'] !== $mime) {
                $fail('The image contents could not be verified.');
            }
        }
    }
}
