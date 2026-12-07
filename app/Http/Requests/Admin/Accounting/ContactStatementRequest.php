<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\ContactStatement;
use App\Models\Pas\School;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ContactStatementRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->isMethod('GET')) {
            $today = CarbonImmutable::today();
            $this->merge([
                'type' => $this->input('type', 'customer'),
                'from' => $this->input('from', $today->startOfMonth()->toDateString()),
                'to' => $this->input('to', $today->toDateString()),
            ]);
        }
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return School::current() instanceof School
            && Gate::allows($this->isMethod('GET') ? 'viewAny' : 'create', ContactStatement::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'contact_id' => [$this->isMethod('GET') ? 'nullable' : 'required', 'integer', 'min:1'],
            'type' => ['required', 'in:customer,supplier'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'preview_fingerprint' => [$this->isMethod('GET') ? 'nullable' : 'required', 'regex:/^[a-f0-9]{64}$/D'],
            'creation_key' => [$this->isMethod('GET') ? 'nullable' : 'required', 'uuid'],
        ];
    }
}
