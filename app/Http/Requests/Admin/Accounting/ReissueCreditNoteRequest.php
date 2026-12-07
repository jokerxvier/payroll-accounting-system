<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\CreditNote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ReissueCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $note = $this->route('creditNote');

        return $note instanceof CreditNote && Gate::allows('reissue', $note)
            && Gate::allows('create', CreditNote::class) && Gate::allows('void', $note);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'void_date' => ['required', 'date_format:Y-m-d'],
            'reissue_reason' => ['required', 'string', 'max:2000'],
            'issue_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:void_date'],
            'amount_centavos' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'reason' => ['required', 'string', 'max:2000'],
            'source_invoice_line_ids' => ['sometimes', 'array', 'max:200'],
            'source_invoice_line_ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return array{issue_date:string,amount_centavos:int,reason:string,source_invoice_line_ids:list<int>} */
    public function creditData(): array
    {
        return ['issue_date' => $this->string('issue_date')->toString(), 'amount_centavos' => $this->integer('amount_centavos'), 'reason' => $this->string('reason')->toString(), 'source_invoice_line_ids' => array_values(array_map('intval', (array) $this->input('source_invoice_line_ids', [])))];
    }
}
