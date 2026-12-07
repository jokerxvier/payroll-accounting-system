<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Pas\School;
use App\Models\Pas\SchoolRoleAssignment;
use App\Policies\Pas\SchoolRoleAssignmentPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Multitenancy\Models\Tenant;

final class UpdateSchoolAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        $school = Tenant::current();
        $user = $this->user();

        return $school instanceof School && $user !== null
            && app(SchoolRoleAssignmentPolicy::class)->viewAny($user, $school);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'school_id' => ['required', 'integer', Rule::in([Tenant::current()?->getKey()])],
            'role' => ['required', 'string', Rule::in(SchoolRoleAssignment::ROLES)],
            'enabled' => ['required', 'boolean'],
        ];
    }
}
