<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\Lms\User as LmsUser;
use App\Models\Pas\School;
use App\Models\Pas\SchoolRoleAssignment;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Models\Tenant;
use Throwable;

/** Refresh the LMS baseline, then apply explicit school grants and revocations. */
final class AssignPayrollRoleOnLogin
{
    public function handle(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || $user->getAttribute('lms_user_id') === null) {
            return;
        }

        $school = Tenant::current();
        if (! $school instanceof School || (int) $user->getAttribute('school_id') !== (int) $school->id) {
            return;
        }

        try {
            $rawRoleId = LmsUser::query()->whereKey($user->getAttribute('lms_user_id'))->value('role_id');
        } catch (Throwable $exception) {
            report($exception);
            $rawRoleId = null;
        }

        $roleId = $rawRoleId === null ? null : (int) $rawRoleId;
        /** @var list<int> $allowlist */
        $allowlist = (array) config('payroll.employee_role_allowlist', []);
        /** @var array<int, string> $mapping */
        $mapping = (array) config('payroll.lms_role_to_payroll_role', []);
        $eligible = $roleId !== null && in_array($roleId, $allowlist, true);

        DB::transaction(function () use ($user, $school, $eligible, $mapping, $roleId): void {
            $lockedSchool = School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $lockedSchool->is_active || (int) $lockedUser->getAttribute('school_id') !== (int) $school->id
                || $lockedUser->getAttribute('lms_user_id') !== $user->getAttribute('lms_user_id')) {
                return;
            }

            $roles = [];
            if ($eligible) {
                $baseline = $mapping[$roleId] ?? 'employee';
                // The LMS cannot confer cross-school platform privileges.
                $roles = [$baseline === 'platform-admin' ? 'employee' : $baseline];
                $assignments = SchoolRoleAssignment::query()->where('school_id', $school->id)
                    ->where('user_id', $user->id)->lockForUpdate()->get();
                foreach ($assignments as $assignment) {
                    if (! in_array($assignment->role, SchoolRoleAssignment::ROLES, true)) {
                        continue;
                    }
                    $roles = array_values(array_diff($roles, [$assignment->role]));
                    if ($assignment->enabled) {
                        $roles[] = $assignment->role;
                    }
                }
                if ($roles === []) {
                    $roles = ['employee'];
                }
            } else {
                Log::warning('Login: LMS role_id outside payroll allowlist; payroll roles removed.', [
                    'user_id' => $user->id,
                    'lms_role_id' => $roleId,
                ]);
            }

            $lockedUser->syncRoles(array_values(array_unique($roles)));
        });
        $user->unsetRelation('roles');
    }
}
