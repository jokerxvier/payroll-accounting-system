<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class RetryPayrollRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('recalculate', $this->route('payrollRun')) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['calculation_revision' => ['present', 'nullable', 'uuid']];
    }
}
