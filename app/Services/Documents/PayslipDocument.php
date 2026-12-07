<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\Lms\Staff;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Services\SchoolLogo;
use App\Support\CurrencyFormatter;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Multitenancy\Models\Tenant;

final class PayslipDocument
{
    public function __construct(private readonly DocumentArchiveStore $archives) {}

    public function canRender(PayrollRun $run): bool
    {
        $school = Tenant::current();
        if (! $school instanceof School || ! $run->exists || (int) $run->getAttribute('school_id') !== $school->id) {
            return false;
        }

        return $this->isFinal($run) || (in_array($run->status, [
            PayrollRun::STATUS_COMPUTED, PayrollRun::STATUS_PENDING_APPROVAL, PayrollRun::STATUS_APPROVED,
        ], true) && $run->isCurrentCalculation());
    }

    public function assertRenderable(PayrollRun $run): void
    {
        if (! $this->canRender($run)) {
            throw new DomainException('Recalculate this payroll successfully before viewing or downloading payslips.');
        }
    }

    /** @template T
     * @param  Closure(PayrollRun, Payslip): T  $render
     * @return T
     */
    private function withCurrentDocument(PayrollRun $run, Payslip $payslip, Closure $render): mixed
    {
        $this->validate($run, $payslip);

        return DB::transaction(function () use ($run, $payslip, $render): mixed {
            School::query()->whereKey($run->getAttribute('school_id'))->lockForUpdate()->firstOrFail();
            $current = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            $this->assertRenderable($current);
            $slip = $current->payslips()->whereKey($payslip->id)->first();
            if ($slip === null) {
                throw new DomainException('This payslip was replaced. Open the current payroll result.');
            }

            return $render($current, $slip);
        });
    }

    public function captureRun(PayrollRun $run): void
    {
        $school = Tenant::current();
        if (! $school instanceof School || ! $run->exists || (int) $run->getAttribute('school_id') !== $school->id) {
            throw new DomainException('This payroll run does not belong to the current organisation.');
        }
        if ($run->status !== PayrollRun::STATUS_POSTED) {
            throw new DomainException('Only posted payroll can be archived.');
        }

        $run->payslips()->chunkById(100, function ($payslips) use ($run): void {
            foreach ($payslips as $payslip) {
                $this->archive($run, $payslip, false);
            }
        });
    }

    private function validate(PayrollRun $run, Payslip $payslip): void
    {
        $school = $this->archives->assertTenant($payslip);
        if ((int) $run->getAttribute('school_id') !== $school->id || $payslip->payroll_run_id !== $run->id) {
            throw new DomainException('The payslip does not belong to this payroll run.');
        }
    }

    private function isFinal(PayrollRun $run): bool
    {
        return in_array($run->status, [PayrollRun::STATUS_POSTED, PayrollRun::STATUS_VOIDED], true);
    }

    private function archive(PayrollRun $run, Payslip $payslip, bool $reconstructed): DocumentArchive
    {
        $this->validate($run, $payslip);
        if ($archive = $this->archives->find($payslip)) {
            return $archive;
        }

        $vm = $this->liveViewModel($run, $payslip);
        $vm['documentNotice'] = $reconstructed
            ? 'Reconstructed copy — the original issued appearance was not archived. Archived on '.now()->toDateString().'.'
            : null;

        return $this->archives->capture($payslip, view('payslips.pdf', $vm)->render(), $vm,
            $vm['currency'], $vm['currencyDisplay'], $reconstructed);
    }

    /** @return array<string, mixed> */
    public function viewModel(PayrollRun $run, Payslip $payslip): array
    {
        return $this->withCurrentDocument($run, $payslip, fn (PayrollRun $current, Payslip $slip): array => $this->isFinal($current)
            ? $this->archive($current, $slip, true)->metadata
            : $this->liveViewModel($current, $slip));
    }

    public function bytes(PayrollRun $run, Payslip $payslip): string
    {
        return $this->withCurrentDocument($run, $payslip, fn (PayrollRun $current, Payslip $slip): string => $this->isFinal($current)
            ? $this->archives->bytes($this->archive($current, $slip, true), $current->status === PayrollRun::STATUS_VOIDED)
            : $this->archives->render(view('payslips.pdf', $this->liveViewModel($current, $slip))->render()));
    }

    /** @return array<string, mixed> */
    private function liveViewModel(PayrollRun $run, Payslip $payslip): array
    {
        $this->validate($run, $payslip);
        $run->loadMissing('payPeriod');
        $staff = Staff::query()
            ->where('id', $payslip->lms_staff_id)
            ->first(['id', 'full_name', 'staff_no', 'email']);

        $profile = EmployeeProfile::query()
            ->where('lms_staff_id', $payslip->lms_staff_id)
            ->first();

        $auditLines = $payslip->audit_lines ?? [];

        return [
            'currency' => $payslip->currency ?? $run->currency ?? 'PHP',
            'currencyDisplay' => CurrencyFormatter::display(),
            'documentNotice' => null,
            'run' => [
                'id' => $run->id,
                'status' => $run->status,
                'currency' => $run->currency ?? 'PHP',
                'pay_period' => $run->policy_snapshot['period'] ?? ($run->payPeriod ? [
                    'code' => $run->payPeriod->code,
                    'start_date' => $run->payPeriod->start_date->toDateString(),
                    'end_date' => $run->payPeriod->end_date->toDateString(),
                    'cutoff_date' => $run->payPeriod->cutoff_date?->toDateString(),
                ] : null),
            ],
            'payslip' => [
                'id' => $payslip->id,
                'currency' => $payslip->currency ?? $run->currency ?? 'PHP',
                'currency_display' => CurrencyFormatter::display(),
                'audit_lines' => $auditLines,
                'computed_at' => $payslip->computed_at->toIso8601String(),
                'lms_staff_id' => $payslip->lms_staff_id,
                'gross_pay_centavos' => $payslip->gross_pay_centavos,
                'total_employee_deductions_centavos' => $payslip->total_employee_deductions_centavos,
                'total_employer_contributions_centavos' => $payslip->total_employer_contributions_centavos,
                'net_pay_centavos' => $payslip->net_pay_centavos,
                'taxable_income_centavos' => $payslip->taxable_income_centavos,
                'applied_exemptions' => $payslip->applied_exemptions ?? [],
                'computed_at_formatted' => $payslip->computed_at->format('F j, Y'),
            ],
            'employee' => [
                'lms_staff_id' => $payslip->lms_staff_id,
                'staff_no' => $staff?->getAttribute('staff_no'),
                'full_name' => $staff?->getAttribute('full_name'),
                'email' => $staff?->getAttribute('email'),
                'tin' => $profile?->tin,
                'sss_number' => $profile?->sss_number,
                'philhealth_number' => $profile?->philhealth_number,
                'pagibig_number' => $profile?->pagibig_number,
            ],
            'earnings' => array_values(array_filter(
                $auditLines,
                fn (array $l): bool => ($l['bucket'] ?? null) === 'earning',
            )),
            'deductions' => array_values(array_filter(
                $auditLines,
                fn (array $l): bool => ($l['bucket'] ?? null) === 'employee_deduction',
            )),
            'employer_lines' => array_values(array_filter(
                $auditLines,
                fn (array $l): bool => ($l['bucket'] ?? null) === 'employer_contribution',
            )),
            // The employer, which this document did not name at all before.
            // Resolved in BOTH view models on purpose — they are deliberately
            // duplicated, and a field the template reads that appears in only
            // one of them throws an undefined variable on the other path.
            'school' => (function (): array {
                $tenant = Tenant::current();
                $school = $tenant instanceof School ? $tenant : null;

                return [
                    'name' => $school === null
                        ? null
                        : ($school->registered_name ?? $school->name),
                    // A payslip is routinely handed to a bank or a landlord as
                    // proof of employment, so the employer has to be
                    // identifiable on it and not merely named.
                    'tin' => $school?->tin,
                    'address' => $school?->business_address,
                    'logo' => app(SchoolLogo::class)->dataUri($school),
                    'logo_url' => app(SchoolLogo::class)->url($school),
                ];
            })(),
        ];
    }
}
