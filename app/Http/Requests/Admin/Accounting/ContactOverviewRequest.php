<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ContactOverviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view', $this->route('contact')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $contact = $this->route('contact');
        $search = $this->query('search', '');
        $this->merge([
            'tab' => $this->query('tab', 'activity'),
            'category' => $this->query('category', $contact instanceof Contact && ! $contact->is_customer && $contact->is_supplier ? 'bills' : 'invoices'),
            'search' => is_string($search) ? trim($search) : $search,
            'status' => $this->query('status', ''),
            'email' => $this->query('email', 'all'),
            'sort' => $this->query('sort', 'date'),
            'direction' => $this->query('direction', 'desc'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tab' => ['required', Rule::in(['activity', 'details', 'financial', 'documents'])],
            'category' => ['required', Rule::in(['invoices', 'bills', 'payments', 'credits'])],
            'search' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', Rule::in(['draft', 'approved', 'sent', 'partially_paid', 'paid', 'voided', 'posted'])],
            'email' => ['required', Rule::in(['all', 'pending'])],
            'sort' => ['required', Rule::in(['date', 'number', 'amount'])],
            'direction' => ['required', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'return_to' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
