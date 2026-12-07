<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class PayrollRunRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = match ($this->route()?->getActionMethod()) {
            'submit' => 'submit', 'approve' => 'approve', 'post' => 'post', 'void' => 'void', 'destroy' => 'delete',
            default => null,
        };

        return $ability !== null && ($this->user()?->can($ability, $this->route('payrollRun')) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['calculation_revision' => ['present', 'nullable', 'uuid']];
    }
}
