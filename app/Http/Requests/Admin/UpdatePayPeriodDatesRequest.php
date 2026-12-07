<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\Payroll\PayPeriodDateRules;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePayPeriodDatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('editDates', $this->route('payPeriod')) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return PayPeriodDateRules::dates() + [
            'revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:2000', 'regex:/\S/'],
        ];
    }
}
