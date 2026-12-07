<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Models\Pas\AuditLog;
use App\Models\Pas\PayrollRun;
use DomainException;
use Illuminate\Support\Facades\DB;

final class RetryPayrollRunAction
{
    public function __construct(private readonly LockPayrollRunAction $lock, private readonly PreparePayrollRunAction $prepare) {}

    public function execute(PayrollRun $run, int $actorUserId, ?string $expectedRevision): PayrollRun
    {
        return DB::transaction(function () use ($run, $actorUserId, $expectedRevision): PayrollRun {
            $locked = $this->lock->execute($run);
            if (! $locked->isMutable() || $locked->calculation_revision !== $expectedRevision) {
                throw new DomainException('The payroll run changed or cannot be recalculated. Reload before continuing.');
            }
            if (PayrollRun::query()->where('school_id', $locked->school_id)->where('pay_period_id', $locked->pay_period_id)->whereNotIn('status', [PayrollRun::STATUS_DRAFT, PayrollRun::STATUS_COMPUTED])->exists()) {
                throw new DomainException('Another payroll run protects this pay period from recalculation.');
            }
            $before = ['calculation_revision' => $locked->calculation_revision, 'pay_period_revision' => $locked->pay_period_revision, 'calculation_error' => $locked->calculation_error];
            $prepared = $this->prepare->execute($locked->payPeriod ?? throw new DomainException('The payroll period is missing.'), $locked);
            AuditLog::query()->create([
                'school_id' => $locked->school_id, 'auditable_type' => PayrollRun::class, 'auditable_id' => $locked->id,
                'actor_id' => $actorUserId, 'action' => 'calculation_retried', 'before' => $before,
                'after' => ['calculation_revision' => $prepared->calculation_revision, 'pay_period_revision' => $prepared->pay_period_revision], 'created_at' => now(),
            ]);

            return $prepared;
        });
    }
}
