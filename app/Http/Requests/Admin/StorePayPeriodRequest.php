<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Pas\PayPeriod;
use App\Services\Payroll\PayPeriodDateRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePayPeriodRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['cutoff_date' => null]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', PayPeriod::class) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return PayPeriodDateRules::dates() + [
            'code' => ['required', 'string', 'max:32'],
            'frequency' => ['required', Rule::in(PayPeriod::FREQUENCIES)],
            'status' => ['required', Rule::in(PayPeriod::STATUSES)],
        ];
    }
}
