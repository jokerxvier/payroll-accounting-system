<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\Invoice;
use App\Services\Accounting\InvoiceReissueRules;
use Illuminate\Support\Facades\Gate;

final class ReissueInvoiceRequest extends InvoiceRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'type' => Invoice::TYPE_SALES,
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : $this->input('reason'),
        ]);
    }

    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice
            && Gate::allows('reissue', $invoice)
            && Gate::allows('create', Invoice::class)
            && Gate::allows('void', $invoice)
            && app(InvoiceReissueRules::class)->refusal($invoice) === null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $invoice = $this->route('invoice');

        return [
            ...parent::rules(),
            'reason' => ['required', 'string', 'max:255'],
            'reversal_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.($invoice instanceof Invoice ? $invoice->issue_date->toDateString() : 'today')],
            'repeat' => ['sometimes', 'boolean', 'declined'],
            'recurrence' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'reason.required' => 'Enter a reason for voiding and replacing this invoice.',
            'reversal_date.after_or_equal' => 'The void date cannot precede the original invoice date.',
            'repeat.declined' => 'A replacement does not create another recurring schedule.',
        ];
    }
}
