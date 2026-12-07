<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Models\Pas\AuditLog;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use App\Services\Payroll\PayPeriodDateRules;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class UpdatePayPeriodDatesAction
{
    public function __construct(private readonly PayPeriodDateRules $dates, private readonly PreparePayrollRunAction $prepare) {}

    /** @param array<string, mixed> $dates */
    public function execute(PayPeriod $period, array $dates, int $actorUserId, string $reason, int $expectedRevision): PayPeriod
    {
        $school = School::current();
        if ($school === null || $school->id !== (int) $period->school_id) {
            throw new DomainException('Pay period changes require the current organisation.');
        }
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:2000', 'regex:/\S/']])->validate();

        return DB::transaction(function () use ($school, $period, $dates, $actorUserId, $reason, $expectedRevision): PayPeriod {
            OrganisationCurrency::lock($school->id);
            $period = PayPeriod::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($period->id);
            if ($period->revision !== $expectedRevision) {
                throw new DomainException('The pay period changed. Reload before editing its dates.');
            }
            $runs = PayrollRun::query()->where('school_id', $school->id)->where('pay_period_id', $period->id)->orderBy('id')->lockForUpdate()->get();
            if ($runs->contains(fn (PayrollRun $run): bool => ! $run->isMutable())) {
                throw new DomainException('Dates can change only when every payroll run for this period is draft or computed.');
            }
            $validated = $this->dates->validate($dates, $school->id, $period);
            $before = $period->attributesToArray();
            $period->fill($validated);
            if (! $period->isDirty(['start_date', 'end_date', 'cutoff_date'])) {
                return $period;
            }
            $period->revision++;
            $period->save();
            foreach ($runs as $run) {
                $this->prepare->execute($period, $run);
            }
            AuditLog::query()->create([
                'school_id' => $school->id, 'auditable_type' => PayPeriod::class, 'auditable_id' => $period->id,
                'actor_id' => $actorUserId, 'action' => 'dates_recalculated', 'before' => $before,
                'after' => ['dates' => $validated, 'revision' => $period->revision, 'reason' => trim($reason), 'payroll_run_ids' => $runs->modelKeys()],
                'created_at' => now(),
            ]);

            return $period;
        });
    }
}
