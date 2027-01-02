<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Organisation\UpdateOrganisationSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrganisationRequest;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use App\Services\SchoolLogo;
use App\Services\Statutory\OrganisationContributionSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Multitenancy\Models\Tenant;

/**
 * A school's own identity — what appears on the documents it hands out.
 *
 * Deliberately NOT part of `/admin/schools`, which is platform-admin only
 * because those rows carry every tenant's LMS database credentials. A school
 * correcting its own registered name should not need a cross-tenant
 * administrator, so this screen is gated on the school-scoped role instead —
 * the same shape as the payment-gateway settings beside it.
 *
 * It always edits the CURRENT tenant. There is no school id in the route, so
 * there is nothing to tamper with: whichever school the request resolved to is
 * the one being edited.
 */
final class OrganisationController extends Controller
{
    /**
     * Who may edit the school's own identity.
     *
     * `platform-admin` is listed explicitly. A direct `hasAnyRole()` check
     * bypasses the `Gate::before` short-circuit that normally grants it
     * everything, so omitting it here would lock the cross-tenant operator out
     * of a screen they can reach everywhere else — the same reason
     * `AuditLogController::AUDIT_ROLES` names it.
     *
     * Otherwise this is `AccountingRoles::PAYMENT_GATEWAY`: the letterhead and
     * the merchant credentials are the same trust level, both being things a
     * school presents to the outside world.
     *
     * @var list<string>
     */
    private const ORGANISATION_ROLES = ['platform-admin', 'super-admin'];

    public function __construct(
        private readonly SchoolLogo $logos,
    ) {}

    public function edit(): Response
    {
        $this->authorizeAccess();

        $school = $this->currentSchool();
        abort_if($school === null, 404);

        return Inertia::render('admin/organisation/index', [
            'organisation' => [
                'name' => $school->name,
                'registered_name' => $school->registered_name,
                'tin' => $school->tin,
                'invoice_title' => $school->invoice_title,
                'tax_id_label' => $school->tax_id_label,
                'business_address' => $school->business_address,
                'email' => $school->email,
                'logo_url' => $this->logos->url($school),
                'base_currency' => $school->base_currency,
                'currency_display' => $school->currency_display,
                'currency_locked' => $school->currency_locked_at !== null || app(OrganisationCurrency::class)->hasMonetaryData($school),
            ],
            'contribution_settings' => app(OrganisationContributionSettings::class)->forSchool($school),
        ]);
    }

    public function legacyEdit(): RedirectResponse
    {
        $this->authorizeAccess();

        abort_if($this->currentSchool() === null, 404);

        return to_route('admin.organisation.edit', status: 301);
    }

    public function update(OrganisationRequest $request, UpdateOrganisationSettings $update): RedirectResponse
    {
        $this->authorizeAccess();

        $school = $this->currentSchool();

        abort_if($school === null, 404);

        $update->execute($school, $request->validated(), (int) $request->user()?->id, $request->file('logo'));

        return to_route('admin.organisation.edit')->with('success', 'Organization details saved.');
    }

    private function authorizeAccess(): void
    {
        abort_unless(
            request()->user()?->hasAnyRole(self::ORGANISATION_ROLES) ?? false,
            403,
        );
    }

    /**
     * `Tenant::current()` is typed as Spatie's base model; the columns are ours.
     */
    private function currentSchool(): ?School
    {
        $tenant = Tenant::current();

        return $tenant instanceof School ? $tenant : null;
    }
}
