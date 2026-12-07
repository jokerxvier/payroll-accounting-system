<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Services\Accounting\InternalDocumentNumberAllocator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DocumentNumberingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super-admin', 'platform-admin']) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(InternalDocumentNumberAllocator::DEFAULTS))],
            'prefix' => ['required', 'string', 'regex:/^[A-Z0-9][A-Z0-9-]{0,19}$/D'],
            'padding' => ['required', 'integer', 'between:1,12'],
            'reset_annually' => ['required', 'boolean'],
            'next_number' => ['required', 'integer', 'between:1,999999999999'],
            'year' => ['required', 'integer', 'between:2000,2199'],
        ];
    }
}
