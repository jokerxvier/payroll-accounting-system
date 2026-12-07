<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Models\Pas\PayrollRun;
use App\Models\User;
use App\Policies\Pas\PayrollRunPolicy;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * `pending_approval → approved`. Stamps `approved_at` + the actor.
 *
 * Once approved, the run is locked (`PayrollRun::isLocked()`); voiding is
 * still possible but re-computation isn't. Posting is the only forward
 * transition from here.
 */
final class ApprovePayrollRunAction
{
    public function __construct(private readonly PayrollRunPolicy $policy) {}

    public function execute(PayrollRun $run, int $actorUserId): PayrollRun
    {
        if ($run->status !== PayrollRun::STATUS_PENDING_APPROVAL) {
            throw new DomainException(sprintf(
                'Cannot approve a payroll run from status [%s]. Expected [pending_approval].',
                $run->status,
            ));
        }

        return DB::transaction(function () use ($run, $actorUserId): PayrollRun {
            $lock = app(LockPayrollRunAction::class);
            $locked = $lock->execute($run);
            $lock->assertUnchanged($run, $locked);
            $run = $locked;
            if (! $run->isApprovable()) {
                throw new DomainException('The payroll status changed. Reload before continuing.');
            }
            $actor = User::query()->lockForUpdate()->findOrFail($actorUserId);
            $actor->setRelation('roles', $actor->roles()->lockForUpdate()->get());
            if (! $this->policy->approve($actor, $run, true)) {
                throw new DomainException('Approval requires an authorised approver from this school who did not prepare or submit this payroll.');
            }
            $run->forceFill([
                'status' => PayrollRun::STATUS_APPROVED,
                'approved_at' => now(),
                'approved_by_user_id' => $actorUserId,
            ])->save();

            return $run->fresh();
        });
    }
}
