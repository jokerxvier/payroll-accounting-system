<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Pas\AuditLog;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Repositories\Contracts\PayrollRunRepositoryInterface;
use Illuminate\Support\Collection;

final class EloquentPayrollRunRepository implements PayrollRunRepositoryInterface
{
    public function wasPreparedBy(PayrollRun $run, int $userId, bool $lock = false): bool
    {
        if ($run->submitted_by_user_id === $userId) {
            return true;
        }

        return AuditLog::query()
            ->where('school_id', $run->school_id)
            ->where('actor_id', $userId)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query
                    ->where('auditable_type', PayrollRun::class)
                    ->where('auditable_id', $run->id)
                    ->where(fn ($query) => $query
                        ->where('action', 'created')
                        ->orWhereJsonContainsKey('after->calculation_revision')))
                ->orWhere(fn ($query) => $query
                    ->where('auditable_type', PayPeriod::class)
                    ->where('auditable_id', $run->pay_period_id)
                    ->where('action', 'dates_recalculated')
                    ->whereJsonContains('after->payroll_run_ids', $run->id)))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first(['id']) !== null;
    }

    public function latestNonVoided(): ?PayrollRun
    {
        return PayrollRun::query()
            ->whereNull('voided_at')
            ->with('payPeriod')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    public function recentNonVoided(int $limit): Collection
    {
        return PayrollRun::query()
            ->whereNull('voided_at')
            ->with('payPeriod')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
