<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Lms\User as LmsUser;
use App\Models\Pas\School;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Multitenancy\Models\Tenant;

/**
 * Upserts a row in `pas_users` from the canonical LMS user record.
 *
 * Phase D.3 dropped id-preservation. The composite unique
 * `(school_id, lms_user_id)` is the authoritative key for an LMS user's
 * payroll mirror. New rows take an auto-increment id; the 5 FKs from
 * `pas_*` into `pas_users(id)` continue to work because `Auth::id()`
 * returns `pas_users.id` at write time, never the LMS `users.id`.
 *
 * Mirrors the LMS password hash so Fortify's session continuity (password
 * confirmation, 2FA challenge) works without re-querying LMS on every
 * request. The next successful login refreshes the hash if it has rotated
 * upstream — the LMS remains the identity master.
 *
 * Invoked from `FortifyServiceProvider::configureAuthentication()` after a
 * successful password verification against the LMS.
 */
final class UpsertPasUserFromLms
{
    public function __invoke(LmsUser $lmsUser): User
    {
        $now = Carbon::now();

        $currentTenant = Tenant::current();
        if (! $currentTenant instanceof School || ! $currentTenant->is_active) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        $tenantSchoolId = $currentTenant->id;
        $existing = DB::table('pas_users')
            ->where('school_id', $tenantSchoolId)
            ->where('lms_user_id', $lmsUser->id)
            ->first();

        $emailOwner = DB::table('pas_users')->where('email', $lmsUser->email)->first();
        if ($existing === null && $emailOwner !== null) {
            // Only the original default school's legacy, LMS-linked identity
            // may be bound for the first time. Email alone never transfers roles.
            if ($currentTenant->slug !== 'default' || $emailOwner->school_id !== null
                || $emailOwner->lms_user_id === null || (int) $emailOwner->lms_user_id !== (int) $lmsUser->id) {
                throw ValidationException::withMessages(['email' => __('auth.failed')]);
            }
            $existing = $emailOwner;
        } elseif ($existing !== null && $emailOwner !== null && (int) $existing->id !== (int) $emailOwner->id) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $payload = [
            'lms_user_id' => $lmsUser->id,
            'school_id' => $tenantSchoolId,
            'name' => (string) ($lmsUser->getAttribute('full_name') ?? $lmsUser->getAttribute('name') ?? ''),
            'email' => (string) $lmsUser->email,
            'password' => (string) $lmsUser->password,
            'remember_token' => $lmsUser->getAttribute('remember_token'),
            'email_verified_at' => $lmsUser->getAttribute('email_verified_at'),
            'updated_at' => $now,
        ];

        if ($existing === null) {
            // No `id` preset — let auto-increment assign. The new row's id
            // will not match $lmsUser->id; that's fine because Auth::id()
            // returns pas_users.id (whatever it is) at write time, so all
            // subsequent FK writes from pas_* into pas_users(id) continue
            // to work.
            $payload['created_at'] = $now;
            // Fortify-owned columns are left at their schema defaults (null)
            // on first insert; the user enrolls into 2FA / verifies email
            // through the normal Fortify flows after login.
            $resolvedId = (int) DB::table('pas_users')->insertGetId($payload);
        } else {
            DB::table('pas_users')->where('id', $existing->id)->update($payload);
            $resolvedId = (int) $existing->id;
        }

        $user = User::query()->find($resolvedId);

        if ($user === null) {
            throw new RuntimeException(
                "pas_users upsert failed for LMS user id {$lmsUser->id}",
            );
        }

        return $user;
    }
}
