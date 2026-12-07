<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Lms\User as LmsUser;
use App\Models\User;
use App\Repositories\Contracts\SchoolAccessRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

final class EloquentSchoolAccessRepository implements SchoolAccessRepositoryInterface
{
    public function usersForSchool(int $schoolId): Collection
    {
        try {
            $staffIds = LmsUser::query()->whereIn('role_id', (array) config('payroll.employee_role_allowlist', []))->pluck('id');
        } catch (Throwable $exception) {
            report($exception);
            $staffIds = collect();
        }
        $eligibleIds = array_fill_keys($staffIds->all(), true);

        return User::query()
            ->where('school_id', $schoolId)
            ->whereNotNull('lms_user_id')
            ->whereDoesntHave('roles', fn ($query) => $query->where('name', 'platform-admin'))
            ->where(function ($query) use ($staffIds, $schoolId): void {
                $query->whereIn('lms_user_id', $staffIds)
                    ->orWhereHas('roles', fn ($roles) => $roles->whereIn('name', ['super-admin', 'payroll-approver']))
                    ->orWhereExists(function ($assignments) use ($schoolId): void {
                        $assignments->selectRaw('1')->from('pas_school_role_assignments')
                            ->whereColumn('pas_school_role_assignments.user_id', 'pas_users.id')
                            ->where('pas_school_role_assignments.school_id', $schoolId);
                    });
            })
            ->with('roles')
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'email', 'school_id', 'lms_user_id'])
            ->each(fn (User $user) => $user->setAttribute('eligible', isset($eligibleIds[$user->getAttribute('lms_user_id')])));

    }
}
