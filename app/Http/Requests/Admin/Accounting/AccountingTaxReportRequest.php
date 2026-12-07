<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\JournalEntry;
use App\Models\Pas\School;
use App\Support\ReportRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

final class AccountingTaxReportRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $today = ReportRange::today();
        $this->merge([
            'from' => $this->input('from', $today->startOfMonth()->toDateString()),
            'to' => $this->input('to', $today->endOfMonth()->toDateString()),
            'per_page' => $this->input('per_page', 25),
            'format' => $this->input('format', 'xlsx'),
        ]);
    }

    public function authorize(): bool
    {
        return School::current() instanceof School && Gate::allows('viewAny', JournalEntry::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'to' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'per_page' => ['required', 'integer', 'in:25,50,100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'format' => ['required', 'in:pdf,xlsx'],
        ];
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
