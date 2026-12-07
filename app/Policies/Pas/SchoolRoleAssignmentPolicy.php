<?php

declare(strict_types=1);

namespace App\Policies\Pas;

use App\Models\Pas\School;
use App\Models\User;

final class SchoolRoleAssignmentPolicy
{
    public function viewAny(User $user, School $school): bool
    {
        return $this->assign($user, $school, 'payroll-approver');
    }

    public function assign(User $user, School $school, string $role): bool
    {
        if (! $school->is_active || ! in_array($role, ['super-admin', 'payroll-approver'], true)) {
            return false;
        }

        if ($user->getAttribute('lms_user_id') === null && $user->hasRole('platform-admin')) {
            return true;
        }

        return $role === 'payroll-approver'
            && $user->getAttribute('lms_user_id') !== null
            && (int) $user->getAttribute('school_id') === (int) $school->id
            && $user->hasRole('super-admin');
    }
}
