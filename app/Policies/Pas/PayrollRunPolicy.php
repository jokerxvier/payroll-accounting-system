<?php

declare(strict_types=1);

namespace App\Policies\Pas;

use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Models\User;
use App\Repositories\Contracts\PayrollRunRepositoryInterface;

/**
 * Authorization for the payroll-runs admin surface.
 *
 * Maker-checker split: payroll-officer + hr (the "makers") create and submit
 * runs; school administrators and assigned payroll approvers review and
 * approve another user's work. Posting and voiding remain administrator-only.
 *
 * Voiding follows the project's "void don't delete" convention — the action
 * is in this policy but only legal while the run is still pre-posted.
 * Once posted the run is frozen.
 */
final class PayrollRunPolicy
{
    /** @var list<string> */
    private const MAKER_ROLES = ['super-admin', 'payroll-officer', 'hr'];

    /** @var list<string> */
    private const APPROVAL_ROLES = ['super-admin', 'payroll-approver'];

    /** @var list<string> */
    private const READ_ROLES = ['super-admin', 'payroll-officer', 'hr', 'payroll-approver'];

    public function __construct(private readonly PayrollRunRepositoryInterface $runs) {}

    public function viewAny(User $user): bool
    {
        return $this->belongsToCurrentSchool($user) && $user->hasAnyRole(self::READ_ROLES);
    }

    public function view(User $user, PayrollRun $run): bool
    {
        return $this->belongsToCurrentSchool($user, $run) && $user->hasAnyRole(self::READ_ROLES);
    }

    public function create(User $user): bool
    {
        return $this->belongsToCurrentSchool($user) && $user->hasAnyRole(self::MAKER_ROLES);
    }

    /**
     * Submit a `computed` run for approval. Maker action.
     */
    public function submit(User $user, PayrollRun $run): bool
    {
        return $this->belongsToCurrentSchool($user, $run) && $user->hasAnyRole(self::MAKER_ROLES) && $run->isSubmittable();
    }

    /**
     * Approve a `pending_approval` run. Approver action.
     */
    public function approve(User $user, PayrollRun $run, bool $lock = false): bool
    {
        return $this->belongsToCurrentSchool($user, $run)
            && ($this->isPlatformAdmin($user) || $user->hasAnyRole(self::APPROVAL_ROLES))
            && $run->isApprovable()
            && ! $this->isPreparer($user, $run, $lock);
    }

    /**
     * Post an `approved` run. Final transition; approver action.
     */
    public function post(User $user, PayrollRun $run): bool
    {
        return $this->belongsToCurrentSchool($user, $run) && $user->hasRole('super-admin') && $run->isPostable();
    }

    /**
     * Void any non-posted, non-voided run. Approver action.
     */
    public function void(User $user, PayrollRun $run): bool
    {
        return $this->belongsToCurrentSchool($user, $run) && $user->hasRole('super-admin') && $run->isVoidable();
    }

    public function delete(User $user, PayrollRun $run): bool
    {
        return $this->belongsToCurrentSchool($user, $run) && $user->hasAnyRole(self::MAKER_ROLES) && $run->isDeletable();
    }

    public function recalculate(User $user, PayrollRun $run): bool
    {
        return $this->belongsToCurrentSchool($user, $run) && $user->hasAnyRole(self::MAKER_ROLES) && $run->isMutable();
    }

    public function isPreparer(User $user, PayrollRun $run, bool $lock = false): bool
    {
        return $this->runs->wasPreparedBy($run, (int) $user->id, $lock);
    }

    private function belongsToCurrentSchool(User $user, ?PayrollRun $run = null): bool
    {
        $school = School::current();

        return $school !== null
            && ($run === null || (int) $run->school_id === $school->id)
            && ($this->isPlatformAdmin($user) || (int) $user->getAttribute('school_id') === $school->id);
    }

    private function isPlatformAdmin(User $user): bool
    {
        return $user->getAttribute('lms_user_id') === null && $user->hasRole('platform-admin');
    }
}
