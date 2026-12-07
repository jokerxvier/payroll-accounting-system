<?php

declare(strict_types=1);

namespace App\Services\Statutory;

use App\Models\Pas\OrganisationContributionPolicy;
use App\Models\Pas\School;
use App\Models\Pas\StatutoryContribution;
use App\Services\Statutory\Exceptions\NoEffectiveContributionException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;

final class OrganisationContributionSettings
{
    /** @var array<string, string> */
    public const DEFAULT_CONTRIBUTIONS = ['SSS' => 'SSS', 'PHILHEALTH' => 'PhilHealth', 'PAGIBIG' => 'Pag-IBIG', 'BIR_WITHHOLDING' => 'Withholding tax'];

    /** @return array<string, mixed> */
    public function forSchool(School $school): array
    {
        $this->assertCurrentSchool($school);
        $today = CarbonImmutable::today('Asia/Manila');
        $policy = $this->policyOn($school, $today);
        $upcoming = OrganisationContributionPolicy::query()->where('school_id', $school->id)->whereDate('effective_from', '>', $today)->orderBy('effective_from')->orderByDesc('id')->get()->unique(fn (OrganisationContributionPolicy $row): string => $row->effective_from->toDateString())->map(fn (OrganisationContributionPolicy $row): array => ['id' => $row->id, 'effective_from' => $row->effective_from->toDateString(), 'reason' => $row->reason, 'disabled_codes' => $row->disabled_codes, 'employer_paid_codes' => $row->employer_paid_codes])->values()->all();
        $catalog = StatutoryContribution::query()->orderByDesc('effective_from')->orderByDesc('id')->get()->unique('contribution_code')->keyBy('contribution_code');
        $labels = array_merge(self::DEFAULT_CONTRIBUTIONS, $catalog->pluck('label', 'contribution_code')->all());
        $currency = $school->base_currency ?? 'PHP';
        $rows = [];
        foreach ($labels as $code => $label) {
            $rule = $catalog->get($code);
            $ruleCurrency = $rule->currency ?? 'PHP';
            $rows[] = ['code' => $code, 'label' => $label, 'enabled' => ! in_array($code, $policy->disabled_codes ?? [], true), 'employee_share_paid_by_employer' => in_array($code, $policy->employer_paid_codes ?? [], true), 'currency' => $ruleCurrency, 'currency_compatible' => $ruleCurrency === $currency];
        }

        return ['rows' => $rows, 'effective_from' => $policy?->effective_from->toDateString(), 'reason' => $policy->reason ?? '', 'disabled_codes' => $policy->disabled_codes ?? [], 'employer_paid_codes' => $policy->employer_paid_codes ?? [], 'today' => $today->toDateString(), 'upcoming_policies' => $upcoming];
    }

    /** @return array<string, mixed> */
    public function snapshot(School $school, CarbonInterface $date): array
    {
        $this->assertCurrentSchool($school);
        $policy = $this->policyOn($school, $date);
        $currency = $school->base_currency ?? 'PHP';
        if ($currency !== 'PHP' && $policy === null) {
            throw new DomainException('Configure organisation deductions explicitly before computing payroll in this currency.');
        }
        $codes = array_unique(array_merge(array_keys(self::DEFAULT_CONTRIBUTIONS), StatutoryContribution::query()->whereDate('effective_from', '<=', $date)->pluck('contribution_code')->all()));
        $rules = [];
        foreach ($codes as $code) {
            if (in_array($code, $policy->disabled_codes ?? [], true)) {
                continue;
            }
            $rule = StatutoryContribution::current($code, $date) ?? throw NoEffectiveContributionException::for($code, $date);
            if (($rule->currency ?? 'PHP') !== $currency) {
                throw new DomainException("Contribution {$code} is not compatible with organisation currency {$currency}. Disable it explicitly or configure a compatible rate.");
            }
            $rules[] = $rule->attributesToArray();
        }
        usort($rules, static fn (array $a, array $b): int => [$a['application_order'], $a['id']] <=> [$b['application_order'], $b['id']]);

        return ['version' => 1, 'school_id' => $school->id, 'currency' => $currency, 'currency_display' => $school->currency_display, 'period_end' => $date->toDateString(), 'policy_id' => $policy?->id, 'effective_from' => $policy?->effective_from->toDateString(), 'reason' => $policy?->reason, 'disabled_codes' => $policy->disabled_codes ?? [], 'employer_paid_codes' => $policy->employer_paid_codes ?? [], 'rules' => $rules];
    }

    public function policyOn(School $school, CarbonInterface $date): ?OrganisationContributionPolicy
    {
        $this->assertCurrentSchool($school);

        return OrganisationContributionPolicy::query()->where('school_id', $school->id)->whereDate('effective_from', '<=', $date)->orderByDesc('effective_from')->orderByDesc('id')->first();
    }

    public function assertCurrentSchool(School $school): void
    {
        if (School::current()?->getKey() !== $school->getKey()) {
            throw new DomainException('Contribution settings require the current organisation.');
        }
    }
}
