<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Both fields are optional, and sending both empty clears them. Any date is
 * accepted, past ones included: "they said last Friday" is worth recording.
 */
final class ExpectedPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice && Gate::allows('setExpectedPayment', $invoice);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'expected_payment_date' => ['present', 'nullable', 'date_format:Y-m-d'],
            'expected_payment_note' => ['present', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'expected_payment_date' => 'date',
            'expected_payment_note' => 'note',
        ];
    }
}
