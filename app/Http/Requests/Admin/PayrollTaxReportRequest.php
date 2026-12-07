<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\ReportRange;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PayrollTaxReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['platform-admin', 'super-admin', 'payroll-officer', 'hr']) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'to' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'format' => ['sometimes', Rule::in(['xlsx', 'pdf'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $today = ReportRange::today();
        $this->merge([
            'from' => $this->input('from') ?: $today->startOfMonth()->toDateString(),
            'to' => $this->input('to') ?: $today->endOfMonth()->toDateString(),
        ]);
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->hasAny(['from', 'to']) && $this->string('to')->toString() < $this->string('from')->toString()) {
                $validator->errors()->add('to', 'The end date must be on or after the start date.');
            }
        }];
    }
}
