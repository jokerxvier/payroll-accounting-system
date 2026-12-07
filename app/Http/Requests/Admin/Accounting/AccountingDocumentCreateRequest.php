<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\Invoice;
use App\Models\Pas\Payment;
use App\Models\Pas\RecurringInvoice;
use App\Models\Pas\School;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AccountingDocumentCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return School::current() instanceof School
            && Gate::allows('create', $this->isPayment() ? Payment::class : Invoice::class)
            && (! $this->routeIs('admin.recurring-invoices.create') || Gate::allows('create', RecurringInvoice::class));
    }

    protected function prepareForValidation(): void
    {
        $type = $this->routeIs('admin.recurring-invoices.create')
            ? Invoice::TYPE_SALES
            : $this->input('type', $this->isPayment() ? Payment::TYPE_RECEIPT : Invoice::TYPE_SALES);

        $this->merge(['type' => $type]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $customer = in_array($this->input('type'), [Invoice::TYPE_SALES, Payment::TYPE_RECEIPT], true);

        return [
            'type' => ['required', Rule::in($this->isPayment() ? Payment::TYPES : Invoice::TYPES)],
            'contact_id' => [
                'nullable', 'integer', 'min:1',
                Rule::exists('pas_contacts', 'id')
                    ->where('school_id', School::current()?->id)
                    ->where('is_active', true)
                    ->where($customer ? 'is_customer' : 'is_supplier', true),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['contact_id.exists' => 'Choose an active contact with the correct customer or supplier role in this organisation.'];
    }

    private function isPayment(): bool
    {
        return $this->routeIs('admin.payments.create');
    }
}
