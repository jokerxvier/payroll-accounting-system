<?php

declare(strict_types=1);

namespace App\Policies\Pas;

use App\Models\Pas\StatutoryContribution;
use App\Models\User;

/**
 * Payroll administrators and staff retain catalog reads. Only payroll-native
 * platform administrators may change the shared catalog. Historical rows are
 * immutable; tenant-specific switches live in organisation settings instead.
 */
final class StatutoryContributionPolicy
{
    /** @var list<string> */
    private const MANAGE_ROLES = ['super-admin', 'payroll-officer', 'hr'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function view(User $user, StatutoryContribution $row): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function create(User $user): bool
    {
        return $user->lms_user_id === null && $user->hasRole('platform-admin');
    }

    public function update(User $user, StatutoryContribution $row): bool
    {
        return $this->create($user) && $row->isEditable();
    }

    public function void(User $user, StatutoryContribution $row): bool
    {
        return $this->create($user) && $row->isEditable();
    }
}
