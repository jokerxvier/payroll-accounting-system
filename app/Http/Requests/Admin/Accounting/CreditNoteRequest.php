<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\School;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $schoolId = School::current()?->id;

        return [
            'source_invoice_id' => ['required', 'integer', Rule::exists('pas_invoices', 'id')->where('school_id', $schoolId)],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'amount_centavos' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'reason' => ['required', 'string', 'max:2000'],
            'source_invoice_line_ids' => ['sometimes', 'array', 'max:200'],
            'source_invoice_line_ids.*' => ['integer', 'distinct', Rule::exists('pas_invoice_lines', 'id')->where('school_id', $schoolId)],
            'revision' => [$this->isMethod('post') ? 'sometimes' : 'required', 'integer', 'min:1'],
        ];
    }

    /** @return array{issue_date:string,amount_centavos:int,reason:string,source_invoice_line_ids:list<int>} */
    public function creditData(): array
    {
        return ['issue_date' => $this->string('issue_date')->toString(), 'amount_centavos' => $this->integer('amount_centavos'), 'reason' => $this->string('reason')->toString(), 'source_invoice_line_ids' => array_values(array_map('intval', (array) $this->input('source_invoice_line_ids', [])))];
    }
}
