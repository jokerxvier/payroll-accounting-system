<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Models\Pas\OrganisationContributionPolicy;
use App\Models\Pas\School;
use App\Models\Pas\StatutoryContribution;
use App\Services\OrganisationCurrency;
use App\Services\Statutory\OrganisationContributionSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class UpdateOrganisationContributions
{
    public function __construct(private readonly OrganisationContributionSettings $settings, private readonly OrganisationCurrency $currencies) {}

    /** @param array<string, mixed> $data */
    public function execute(School $school, array $data, int $actorId): OrganisationContributionPolicy
    {
        $this->settings->assertCurrentSchool($school);
        $codes = array_unique(array_merge(array_keys(OrganisationContributionSettings::DEFAULT_CONTRIBUTIONS), StatutoryContribution::query()->pluck('contribution_code')->all()));
        $validated = Validator::make($data, [
            'disabled_contribution_codes' => ['present', 'array'],
            'disabled_contribution_codes.*' => ['string', 'distinct', Rule::in($codes)],
            'employer_paid_contribution_codes' => ['present', 'array'],
            'employer_paid_contribution_codes.*' => ['string', 'distinct', Rule::in($codes)],
            'contributions_effective_from' => ['required', 'date_format:Y-m-d'],
            'contributions_reason' => ['required', 'string', 'max:2000', 'regex:/\S/'],
        ])->validate();

        return DB::transaction(function () use ($school, $validated, $actorId): OrganisationContributionPolicy {
            $this->currencies->lock($school->id);
            $disabled = array_values($validated['disabled_contribution_codes']);
            $paid = array_values(array_diff($validated['employer_paid_contribution_codes'], $disabled));
            sort($disabled);
            sort($paid);

            return OrganisationContributionPolicy::query()->create(['school_id' => $school->id, 'effective_from' => $validated['contributions_effective_from'], 'disabled_codes' => $disabled, 'employer_paid_codes' => $paid, 'reason' => trim($validated['contributions_reason']), 'created_by_user_id' => $actorId]);
        });
    }
}
