<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Pas\Currency;
use App\Support\CurrencyDefinitions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCurrencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Currency::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'size:3', Rule::in(array_column(CurrencyDefinitions::all(), 'code')), Rule::unique(Currency::class, 'code')],
            'is_enabled' => ['required', 'boolean'],
            'name' => ['prohibited'],
            'symbol' => ['prohibited'],
            'decimal_places' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.in' => 'Choose a supported currency with two decimal places.',
            'code.unique' => 'This currency has already been added.',
        ];
    }
}
