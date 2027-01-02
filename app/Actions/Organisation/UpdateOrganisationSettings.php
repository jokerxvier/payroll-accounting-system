<?php

declare(strict_types=1);

namespace App\Actions\Organisation;

use App\Actions\Payroll\UpdateOrganisationContributions;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use App\Services\SchoolLogo;
use App\Services\Statutory\OrganisationContributionSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class UpdateOrganisationSettings
{
    public function __construct(
        private readonly OrganisationContributionSettings $contributions,
        private readonly UpdateOrganisationContributions $updateContributions,
        private readonly SchoolLogo $logos,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(School $school, array $data, int $actorId, ?UploadedFile $logo = null): void
    {
        $this->contributions->assertCurrentSchool($school);
        DB::transaction(function () use ($school, $data, $actorId, $logo): void {
            $locked = OrganisationCurrency::lock($school->id);
            $locked->fill(array_intersect_key($data, array_flip([
                'registered_name', 'tin', 'invoice_title', 'tax_id_label', 'business_address', 'email', 'base_currency', 'currency_display',
            ])));
            $locked->save();

            if (array_key_exists('disabled_contribution_codes', $data)) {
                $current = $this->contributions->forSchool($locked);
                $disabled = $data['disabled_contribution_codes'];
                $paid = $data['employer_paid_contribution_codes'] ?? [];
                $oldDisabled = $current['disabled_codes'];
                $oldPaid = $current['employer_paid_codes'];
                sort($disabled);
                sort($paid);
                sort($oldDisabled);
                sort($oldPaid);
                if ($disabled !== $oldDisabled || $paid !== $oldPaid || trim($data['contributions_reason'] ?? '') !== '') {
                    $this->updateContributions->execute($locked, $data, $actorId);
                }
            }

            if ($logo !== null) {
                $locked->logo_path = $this->logos->store($locked, $logo);
            } elseif ($data['remove_logo'] ?? false) {
                $this->logos->clear($locked);
                $locked->logo_path = null;
            }
            $locked->save();
        });
        $school->refresh();
    }
}
