<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Pas\Currency;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateCurrencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $currency = $this->route('currency');

        return $currency instanceof Currency && ($this->user()?->can('update', $currency) ?? false);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'is_enabled' => ['required', 'boolean'],
            'code' => ['prohibited'],
            'name' => ['prohibited'],
            'symbol' => ['prohibited'],
            'decimal_places' => ['prohibited'],
        ];
    }
}
