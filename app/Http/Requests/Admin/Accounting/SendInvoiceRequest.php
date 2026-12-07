<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class SendInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice
            && $invoice->school_id === School::current()?->id
            && $invoice->isSales()
            && $invoice->isIssued()
            && Gate::allows('send', $invoice);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'email' => ['nullable', 'string', 'email', 'max:160'],
            'intent' => ['sometimes', 'required', Rule::in(['initial', 'resend'])],
        ];
    }
}
