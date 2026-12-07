<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Pas\School;
use Closure;
use Illuminate\Http\Request;
use Spatie\Multitenancy\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rebind tenancy after authentication and before route-model binding.
 * LMS users and school-bound native users must resolve their active school;
 * missing/inactive membership fails closed. Only native platform admins can
 * select another active school through the session-backed switcher.
 */
final class ApplyTenantOverride
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->getAttribute('lms_user_id') !== null) {
            $userSchoolId = $user->getAttribute('school_id');
            abort_unless(is_int($userSchoolId) || (is_string($userSchoolId) && ctype_digit($userSchoolId)), 403);
            abort_unless($this->pivotTo((int) $userSchoolId), 403);

            return $next($request);
        }

        // Strategy 2 — Platform-admin session override. Only payroll-native
        // users (lms_user_id IS NULL) holding the platform-admin role can
        // pivot via the in-app switcher. Both gates must pass, so an
        // accidentally role-stripped platform admin cannot pivot, and a
        // leaked session override on a non-platform-admin payroll-native
        // user (none exist today, but defense in depth) is ignored.
        $isPlatformAdmin = method_exists($user, 'hasRole')
            && $user->hasRole('platform-admin');

        if (! $isPlatformAdmin) {
            $schoolId = $user->getAttribute('school_id');
            abort_unless($schoolId !== null && $this->pivotTo((int) $schoolId), 403);

            return $next($request);
        }

        if (! $request->hasSession()) {
            return $next($request);
        }

        $overrideId = $request->session()->get('current_school_id_override');
        if (! is_int($overrideId) && ! (is_string($overrideId) && ctype_digit($overrideId))) {
            return $next($request);
        }

        $this->pivotTo((int) $overrideId);

        return $next($request);
    }

    private function pivotTo(int $schoolId): bool
    {
        $school = School::query()
            ->whereKey($schoolId)
            ->where('is_active', true)
            ->first();
        if ($school === null) {
            return false;
        }

        $current = Tenant::current();
        if ($current && $current->getKey() === $school->getKey()) {
            return true;
        }

        if ($current) {
            Tenant::forgetCurrent();
        }
        $school->makeCurrent();

        return true;
    }
}
