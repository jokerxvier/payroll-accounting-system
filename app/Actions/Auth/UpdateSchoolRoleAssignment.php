<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Lms\User as LmsUser;
use App\Models\Pas\School;
use App\Models\Pas\SchoolRoleAssignment;
use App\Models\User;
use App\Policies\Pas\SchoolRoleAssignmentPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Multitenancy\Models\Tenant;
use Spatie\Permission\Models\Role;
use Throwable;

final class UpdateSchoolRoleAssignment
{
    public function execute(School $school, User $target, string $role, bool $enabled, User $actor): void
    {
        DB::transaction(function () use ($school, $target, $role, $enabled, $actor): void {
            $school = School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            if ((int) Tenant::current()?->getKey() !== (int) $school->id) {
                throw new AuthorizationException;
            }

            $users = User::query()->whereIn('id', [$actor->id, $target->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($users as $lockedUser) {
                $lockedUser->setRelation('roles', $lockedUser->roles()->orderBy('id')->lockForUpdate()->get());
            }
            $actor = $users->get($actor->id);
            $target = $users->get($target->id);
            if ($actor === null || ! app(SchoolRoleAssignmentPolicy::class)->assign($actor, $school, $role)) {
                throw new AuthorizationException;
            }
            if ($target === null || (int) $target->getAttribute('school_id') !== (int) $school->id
                || $target->getAttribute('lms_user_id') === null || $target->hasRole('platform-admin')) {
                throw new AuthorizationException;
            }

            if ($enabled) {
                try {
                    $lmsRoleId = LmsUser::query()->whereKey($target->getAttribute('lms_user_id'))->value('role_id');
                } catch (Throwable $exception) {
                    report($exception);
                    throw ValidationException::withMessages(['role' => 'School staff could not be verified. Please try again.']);
                }
                if ($lmsRoleId === null || ! in_array((int) $lmsRoleId, (array) config('payroll.employee_role_allowlist', []), true)) {
                    throw ValidationException::withMessages(['role' => 'Only current school staff can receive these roles.']);
                }
            }

            $attributes = [
                'school_id' => $school->id,
                'user_id' => $target->id,
                'role' => $role,
            ];
            $assignment = SchoolRoleAssignment::query()->where($attributes)->lockForUpdate()->first()
                ?? new SchoolRoleAssignment($attributes);
            if (! $assignment->exists || $assignment->enabled !== $enabled) {
                $assignment->fill(['enabled' => $enabled, 'assigned_by_user_id' => $actor->id])->save();
            }

            if ($enabled) {
                $target->assignRole(Role::findOrCreate($role, 'web'));
            } else {
                $target->removeRole($role);
                if ($target->roles()->doesntExist()) {
                    $target->assignRole('employee');
                }
            }
        });

        $target->unsetRelation('roles');
        $actor->unsetRelation('roles');
    }
}
