<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Models\Pas\AuditLog;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Models\Pas\StatutoryContribution;
use App\Models\User;
use App\Services\Statutory\Sss2025Schedule;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Explicit repair of the exact original seeded defect; custom schedules are untouched. */
final class CorrectLegacySssEmployerRate
{
    /** @return array{applied: bool, corrected_rate_ids: list<int>, skipped_rate_ids: list<int>, affected_runs: list<array{id: int, school_id: int, status: string, disposition: string}>} */
    public function execute(bool $apply = false, ?User $actor = null, ?string $reason = null): array
    {
        if ($apply && ($actor === null || $actor->lms_user_id !== null || ! $actor->hasRole('platform-admin') || trim($reason ?? '') === '')) {
            throw new DomainException('Applying the SSS correction requires a payroll-native platform administrator and a reason.');
        }

        return DB::transaction(function () use ($apply, $actor, $reason): array {
            // Same school→run ordering as generation. Locking all schools keeps
            // new runs from being created between the impact scan and repair.
            if ($apply) {
                School::query()->orderBy('id')->lockForUpdate()->get();
            }
            $rates = StatutoryContribution::query()->where('contribution_code', StatutoryContribution::CODE_SSS)->orderBy('id');
            if ($apply) {
                $rates->lockForUpdate();
            }
            $corrected = [];
            $skipped = [];
            $affected = [];
            foreach ($rates->get() as $rate) {
                if (! $this->isOriginalSeed($rate)) {
                    $skipped[] = $rate->id;

                    continue;
                }
                $runs = PayrollRun::withoutGlobalScopes()->where('currency', 'PHP')->whereHas('payPeriod', fn ($query) => $query->withoutGlobalScopes()->whereDate('end_date', '>=', '2025-01-01'))->with(['payslips' => fn ($query) => $query->withoutGlobalScopes()])->orderBy('id');
                if ($apply) {
                    $runs->lockForUpdate();
                }
                foreach ($runs->get() as $run) {
                    if (! $this->usesRate($run, $rate)) {
                        continue;
                    }
                    if ($apply && $run->status === PayrollRun::STATUS_COMPUTING) {
                        throw new DomainException('An affected payroll is currently computing. Finish or void it, then repeat the impact review.');
                    }
                    $mutable = $run->isMutable();
                    $affected[] = ['id' => $run->id, 'school_id' => (int) $run->school_id, 'status' => $run->status, 'disposition' => $mutable ? 'regenerate' : 'preserve'];
                    if ($apply && $run->status === PayrollRun::STATUS_COMPUTED) {
                        $before = ['status' => $run->status];
                        $run->forceFill(['status' => PayrollRun::STATUS_DRAFT])->save();
                        $this->audit($run, $actor->id, $before, ['status' => PayrollRun::STATUS_DRAFT, 'reason' => $reason, 'rate_id' => $rate->id]);
                    }
                }
                $corrected[] = $rate->id;
                if ($apply) {
                    $before = ['rules' => $rate->rules, 'notes' => $rate->notes];
                    $rate->update(['rules' => ['bands' => Sss2025Schedule::bands()], 'notes' => Sss2025Schedule::NOTES]);
                    $this->audit($rate, $actor->id, $before, ['rules' => $rate->rules, 'notes' => $rate->notes, 'reason' => $reason, 'source' => Sss2025Schedule::SOURCE]);
                }
            }

            return ['applied' => $apply, 'corrected_rate_ids' => $corrected, 'skipped_rate_ids' => $skipped, 'affected_runs' => $affected];
        });
    }

    private function isOriginalSeed(StatutoryContribution $rate): bool
    {
        return $rate->algorithm === StatutoryContribution::ALGORITHM_SALARY_BAND
            && $rate->label === 'SSS Contribution (2025)'
            && $rate->application_order === 10
            && $rate->applies_to === StatutoryContribution::APPLIES_TO_GROSS_PAY
            && $rate->effective_from->toDateString() === '2025-01-01'
            && $rate->effective_to === null && $rate->voided_at === null
            && $rate->currency === 'PHP'
            && $rate->notes === Sss2025Schedule::LEGACY_NOTES
            && $this->hasOriginalRules($rate->rules);
    }

    /** @param array<string, mixed> $rules */
    private function hasOriginalRules(array $rules): bool
    {
        // MySQL normalises JSON object key order; compare values strictly while
        // preserving the salary-band list order and rejecting extra/custom keys.
        if (array_keys($rules) !== ['bands'] || ! is_array($rules['bands']) || count($rules['bands']) !== 61 || ! array_is_list($rules['bands'])) {
            return false;
        }
        foreach (Sss2025Schedule::bands(legacy: true) as $index => $expected) {
            $actual = $rules['bands'][$index];
            if (! is_array($actual) || count($actual) !== count($expected)) {
                return false;
            }
            foreach ($expected as $key => $value) {
                if (! array_key_exists($key, $actual) || $actual[$key] !== $value) {
                    return false;
                }
            }
        }

        return true;
    }

    private function usesRate(PayrollRun $run, StatutoryContribution $rate): bool
    {
        $snapshot = $run->policy_snapshot;
        if ($snapshot !== null) {
            /** @var list<array<string, mixed>> $rules */
            $rules = $snapshot['rules'] ?? [];

            return collect($rules)->contains(fn (array $rule): bool => ($rule['id'] ?? null) === $rate->id);
        }
        if ($run->status === PayrollRun::STATUS_DRAFT || $run->status === PayrollRun::STATUS_COMPUTING) {
            return true;
        }

        return $run->payslips->contains(fn ($slip): bool => collect($slip->audit_lines)->contains(fn (array $line): bool => ($line['code'] ?? null) === 'SSS_EMPLOYER' && ($line['amount'] ?? 0) > 0));
    }

    /** @param array<string, mixed> $before
     * @param  array<string, mixed>  $after
     */
    private function audit(PayrollRun|StatutoryContribution $record, int $actorId, array $before, array $after): void
    {
        // Global rate audits must not inherit whichever tenant a console session
        // happened to select. The explicit row keeps actor/reason with the repair.
        $audit = new AuditLog(['school_id' => $record instanceof PayrollRun ? $record->school_id : null, 'auditable_type' => $record::class, 'auditable_id' => $record->id, 'actor_id' => $actorId, 'action' => 'sss_rate_corrected', 'before' => $before, 'after' => $after, 'created_at' => now()]);
        $audit->saveQuietly();
    }
}
