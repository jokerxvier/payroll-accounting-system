<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\School;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreditNoteTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['revision' => ['required', 'integer', 'min:1']];
        if ($this->routeIs('admin.credit-notes.allocate')) {
            $rules += [
                'invoice_id' => ['required', 'integer', Rule::exists('pas_invoices', 'id')->where('school_id', School::current()?->id)],
                'amount_centavos' => ['required', 'integer', 'min:1', 'max:999999999999'],
                'allocation_date' => ['required', 'date_format:Y-m-d'],
            ];
        }
        if ($this->routeIs('admin.credit-notes.allocations.reverse')) {
            $rules += ['reason' => ['required', 'string', 'max:2000'], 'reversal_date' => ['required', 'date_format:Y-m-d']];
        }
        if ($this->routeIs('admin.credit-notes.void')) {
            $rules += ['reason' => ['required', 'string', 'max:2000'], 'void_date' => ['required', 'date_format:Y-m-d']];
        }
        if ($this->routeIs('admin.credit-notes.send')) {
            $rules += ['email' => ['required', 'email:rfc', 'max:254'], 'idempotency_key' => ['required', 'uuid']];
        }

        return $rules;
    }
}
