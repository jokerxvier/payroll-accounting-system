<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Payroll\ApprovePayrollRunAction;
use App\Actions\Payroll\BuildBulkPayslipsZipAction;
use App\Actions\Payroll\DeletePayrollRunAction;
use App\Actions\Payroll\GeneratePayrollRunAction;
use App\Actions\Payroll\PostPayrollRunAction;
use App\Actions\Payroll\RetryPayrollRunAction;
use App\Actions\Payroll\SubmitPayrollRunForApprovalAction;
use App\Actions\Payroll\VoidPayrollRunAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PayrollRunRevisionRequest;
use App\Http\Requests\Admin\RetryPayrollRunRequest;
use App\Models\Lms\Staff;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Models\User;
use App\Policies\Pas\PayrollRunPolicy;
use App\Services\Documents\PayslipDocument;
use App\Services\OrganisationCurrency;
use App\Support\ContributionLedger;
use App\Support\CurrencyFormatter;
use App\Support\PayslipLabel;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Admin surface for payroll runs (Phase 3 Week 9).
 *
 * - index: list runs grouped by status (most recent first)
 * - create: pick an open PayPeriod, click Generate
 * - store: dispatches GeneratePayrollRunAction; redirects to show
 * - show: run detail with totals + payslips + computing-state progress
 *
 * Voiding lives in Week 10's approval workflow — not exposed here yet.
 */
final class PayrollRunController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', PayrollRun::class);

        $runs = PayrollRun::query()
            ->with([
                'payPeriod',
                'submittedBy:id,name',
                'approvedBy:id,name',
                'postedBy:id,name',
                'voidedBy:id,name',
            ])
            // Latest first. Order by id (monotonic) so runs created in the
            // same second don't tie ambiguously the way created_at can.
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (PayrollRun $run): array => self::serialiseRun($run));

        return Inertia::render('admin/payroll-runs/index', [
            'runs' => $runs,
            'can' => [
                'create' => Gate::allows('create', PayrollRun::class),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', PayrollRun::class);

        $periods = PayPeriod::query()
            ->where('status', PayPeriod::STATUS_OPEN)
            ->whereDoesntHave('payrollRuns', fn ($q) => $q
                ->whereIn('status', [PayrollRun::STATUS_COMPUTING, PayrollRun::STATUS_PENDING_APPROVAL, PayrollRun::STATUS_APPROVED, PayrollRun::STATUS_POSTED]))
            ->orderBy('start_date', 'desc')
            ->limit(50)
            ->get()
            ->map(fn (PayPeriod $p): array => [
                'id' => $p->id,
                'code' => $p->code,
                'frequency' => $p->frequency,
                'start_date' => $p->start_date->toDateString(),
                'end_date' => $p->end_date->toDateString(),
                'revision' => $p->revision,
                'locked_by_run' => null,
            ]);

        return Inertia::render('admin/payroll-runs/create', [
            'periods' => $periods->all(),
            // How many employees a run will process — lets the UI set scale
            // expectations up front. Mirrors GeneratePayrollRunAction's filter.
            'active_employee_count' => EmployeeProfile::query()
                ->where('is_active', true)
                ->count(),
        ]);
    }

    public function store(Request $request, GeneratePayrollRunAction $action): RedirectResponse
    {
        Gate::authorize('create', PayrollRun::class);

        $data = $request->validate([
            'period_revision' => ['required', 'integer', 'min:1'],
            'pay_period_id' => [
                'required',
                'integer',
                Rule::exists('pas_pay_periods', 'id')->where('status', PayPeriod::STATUS_OPEN)->where('school_id', School::current()?->id),
            ],
        ]);

        $period = PayPeriod::query()->findOrFail((int) $data['pay_period_id']);
        if ($period->revision !== (int) $data['period_revision']) {
            return back()->withErrors(['pay_period_id' => 'The earning dates changed. Refresh and review the pay period before generating payroll.']);
        }

        try {
            $run = $action->execute($period);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['pay_period_id' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.payroll-runs.show', $run->id)
            ->with('success', 'Payroll run generation started.');
    }

    public function show(PayrollRun $payrollRun): Response
    {
        Gate::authorize('view', $payrollRun);

        $payrollRun->load([
            'payPeriod',
            'submittedBy:id,name',
            'approvedBy:id,name',
            'postedBy:id,name',
            'voidedBy:id,name',
        ]);
        $payslips = $payrollRun
            ->payslips()
            ->orderBy('lms_staff_id')
            ->paginate(25)
            ->withQueryString();

        // One LMS query for the whole page — no N+1. Read-only LMS connection
        // is enforced by the ReadOnlyModel base class. `full_name` is a real
        // column on sm_staffs (verified via Schema::getColumnListing), so we
        // select it directly rather than rely on an accessor — there's no
        // getFullNameAttribute that derives from first+last.
        $staffNames = Staff::query()
            ->whereIn('id', collect($payslips->items())->pluck('lms_staff_id')->unique())
            ->get(['id', 'full_name'])
            ->keyBy('id');

        $payslips->through(fn ($p): array => [
            'id' => $p->id,
            'lms_staff_id' => $p->lms_staff_id,
            'staff_name' => $staffNames->get((int) $p->lms_staff_id)?->full_name,
            'gross_pay_centavos' => $p->gross_pay_centavos,
            'total_employee_deductions_centavos' => $p->total_employee_deductions_centavos,
            'total_employer_contributions_centavos' => $p->total_employer_contributions_centavos,
            'net_pay_centavos' => $p->net_pay_centavos,
            'taxable_income_centavos' => $p->taxable_income_centavos,
            'applied_exemptions' => $p->applied_exemptions ?? [],
            'audit_lines' => $p->audit_lines ?? [],
        ]);

        $viewer = auth()->user();
        $approvalBlocked = $viewer instanceof User
            && $payrollRun->status === PayrollRun::STATUS_PENDING_APPROVAL
            && app(PayrollRunPolicy::class)->isPreparer($viewer, $payrollRun);

        return Inertia::render('admin/payroll-runs/show', [
            'run' => self::serialiseRun($payrollRun),
            'approval_blocked_reason' => $approvalBlocked
                ? 'You prepared or submitted this payroll. Another authorised approver must approve it.'
                : null,
            'payslips' => $payslips,
            'progress' => [
                // total() spans every page, so the computing progress bar
                // stays correct regardless of which page is being viewed.
                'persisted_payslips' => $payslips->total(),
                'total_employees' => $payrollRun->total_employees,
            ],
            // AND each gate check with the run's status predicate. The
            // platform-admin Gate::before short-circuit returns true for
            // every ability regardless of status, so without the predicate a
            // platform-admin would see all four buttons even on a posted or
            // voided run. The predicates are the single source of truth for
            // which transition is legal at the current status.
            'can' => [
                'submit' => Gate::allows('submit', $payrollRun) && $payrollRun->isSubmittable(),
                'approve' => Gate::allows('approve', $payrollRun) && $payrollRun->isApprovable() && ! $approvalBlocked,
                'post' => Gate::allows('post', $payrollRun) && $payrollRun->isPostable(),
                'void' => Gate::allows('void', $payrollRun) && $payrollRun->isVoidable(),
                'delete' => Gate::allows('delete', $payrollRun) && $payrollRun->isDeletable(),
                'recalculate' => Gate::allows('recalculate', $payrollRun) && $payrollRun->isMutable()
                    && ! $payrollRun->payPeriod?->payrollRuns()->whereNotIn('status', [PayrollRun::STATUS_DRAFT, PayrollRun::STATUS_COMPUTED])->exists(),
                'manage_period_dates' => $payrollRun->payPeriod !== null && Gate::allows('editDates', $payrollRun->payPeriod),
                'download_payslips' => app(PayslipDocument::class)->canRender($payrollRun),
                'build_bulk_pdfs' => app(PayslipDocument::class)->canRender($payrollRun),
            ],
        ]);
    }

    public function submit(PayrollRunRevisionRequest $request, PayrollRun $payrollRun, SubmitPayrollRunForApprovalAction $action): RedirectResponse
    {
        Gate::authorize('submit', $payrollRun);
        $this->assertReviewedRevision($request, $payrollRun);

        try {
            $action->execute($payrollRun, (int) auth()->id());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.payroll-runs.show', $payrollRun->id)
            ->with('success', 'Payroll run submitted for approval.');
    }

    public function approve(PayrollRunRevisionRequest $request, PayrollRun $payrollRun, ApprovePayrollRunAction $action): RedirectResponse
    {
        Gate::authorize('approve', $payrollRun);
        $this->assertReviewedRevision($request, $payrollRun);

        try {
            $action->execute($payrollRun, (int) auth()->id());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.payroll-runs.show', $payrollRun->id)
            ->with('success', 'Payroll run approved.');
    }

    public function post(PayrollRunRevisionRequest $request, PayrollRun $payrollRun, PostPayrollRunAction $action): RedirectResponse
    {
        Gate::authorize('post', $payrollRun);
        $this->assertReviewedRevision($request, $payrollRun);

        try {
            $action->execute($payrollRun, (int) auth()->id());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.payroll-runs.show', $payrollRun->id)
            ->with('success', 'Payroll run posted. Final state.');
    }

    public function void(PayrollRunRevisionRequest $request, PayrollRun $payrollRun, VoidPayrollRunAction $action): RedirectResponse
    {
        Gate::authorize('void', $payrollRun);
        $this->assertReviewedRevision($request, $payrollRun);

        try {
            $action->execute($payrollRun, (int) auth()->id());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.payroll-runs.show', $payrollRun->id)
            ->with('success', 'Payroll run voided. Payslips remain visible for audit.');
    }

    public function destroy(PayrollRunRevisionRequest $request, PayrollRun $payrollRun, DeletePayrollRunAction $action): RedirectResponse
    {
        Gate::authorize('delete', $payrollRun);
        $this->assertReviewedRevision($request, $payrollRun);

        try {
            $action->execute($payrollRun, (int) $request->user()?->id);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.payroll-runs.index')
            ->with('success', 'Payroll run deleted.');
    }

    public function recalculate(RetryPayrollRunRequest $request, PayrollRun $payrollRun, RetryPayrollRunAction $action): RedirectResponse
    {
        Gate::authorize('recalculate', $payrollRun);

        try {
            $action->execute($payrollRun, (int) $request->user()?->id, $request->validated('calculation_revision'));
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.payroll-runs.show', $payrollRun->id)
            ->with('success', 'Payroll recalculation started. Review the new results before submitting for approval.');
    }

    private function assertReviewedRevision(Request $request, PayrollRun $run): void
    {
        if ($request->input('calculation_revision') !== $run->calculation_revision) {
            throw ValidationException::withMessages(['calculation_revision' => 'Payroll has changed. Refresh and review the latest results before continuing.']);
        }
    }

    /**
     * Build the canonical payslip view-model used by both the Inertia
     * HTML page and the dompdf-rendered PDF. Single source of truth so
     * the two surfaces never drift.
     *
     * They drifted anyway, because the page was handed only a third of this
     * and split `audit_lines` itself. Both surfaces now render from the same
     * `earnings` / `deductions` / `employer_lines` this returns.
     *
     * @return array<string, mixed>
     */
    private function payslipViewModel(PayrollRun $run, Payslip $payslip): array
    {
        try {
            $vm = app(PayslipDocument::class)->viewModel($run, $payslip);
        } catch (DomainException) {
            abort(409, 'Payslips changed during this request. Refresh after payroll has finished recalculating.');
        }
        // Lifecycle status remains live; the employee, amounts and branding are archived.
        $summary = self::serialiseRun($run);
        $summary['pay_period'] = array_replace($summary['pay_period'] ?? [], $vm['run']['pay_period'] ?? []);
        $vm['run'] = $summary;

        return $vm;
    }

    /**
     * Standalone payslip view (Phase 3 W11 Stage A). HTML for screen +
     * print. PDF download lands in Stage B as a sibling route.
     */
    public function showPayslip(PayrollRun $payrollRun, Payslip $payslip): Response
    {
        Gate::authorize('view', $payrollRun);
        abort_unless(app(PayslipDocument::class)->canRender($payrollRun), 409, 'Payslips are unavailable until payroll has finished recalculating.');

        // Defensive: the URL pattern lets {payslip} be any id; ensure it
        // belongs to the {run} the user is viewing. Prevents leaking one
        // run's payslips through another run's URL.
        if ($payslip->payroll_run_id !== $payrollRun->id) {
            abort(404);
        }

        $vm = $this->payslipViewModel($payrollRun, $payslip);

        // The screen and the PDF are the same document in two media, so they
        // are handed the same figures rather than each deriving its own. The
        // page used to split `audit_lines` itself and print the raw codes,
        // which is how the two drifted apart in the first place.
        return Inertia::render('admin/payroll-runs/payslips/show', [
            'run' => $vm['run'],
            'payslip' => $vm['payslip'],
            'employee' => $vm['employee'],
            'documentNotice' => $vm['documentNotice'],
            // The VM's logo is a base64 data URI, which dompdf needs and a
            // browser does not: sending it here would put ~300 KB of image
            // into the page payload on every visit instead of letting the
            // web server serve one cacheable file.
            'school' => [
                'name' => $vm['school']['name'],
                'tin' => $vm['school']['tin'],
                'address' => $vm['school']['address'],
                'logo_url' => $vm['school']['logo_url'],
            ],
            'earnings' => PayslipLabel::humaniseLines($vm['earnings']),
            'deductions' => PayslipLabel::humaniseLines($vm['deductions']),
            'employerLines' => PayslipLabel::humaniseLines($vm['employer_lines']),
            'contributions' => ContributionLedger::build(
                $vm['deductions'],
                $vm['employer_lines'],
            ),
        ]);
    }

    /**
     * Stream the payslip as a downloadable PDF (Phase 3 W11 Stage B).
     * Renders the same view-model the Inertia page uses, through a
     * dedicated dompdf-friendly Blade template.
     */
    public function downloadPayslipPdf(PayrollRun $payrollRun, Payslip $payslip): HttpResponse
    {
        Gate::authorize('view', $payrollRun);
        abort_unless(app(PayslipDocument::class)->canRender($payrollRun), 409, 'Payslips are unavailable until payroll has finished recalculating.');

        if ($payslip->payroll_run_id !== $payrollRun->id) {
            abort(404);
        }

        $vm = $this->payslipViewModel($payrollRun, $payslip);

        $filename = sprintf(
            'payslip-%s-staff%d.pdf',
            $vm['run']['pay_period']['code'] ?? ('run'.$vm['run']['id']),
            $vm['payslip']['lms_staff_id'],
        );

        try {
            $bytes = app(PayslipDocument::class)->bytes($payrollRun, $payslip);
        } catch (DomainException) {
            abort(409, 'Payslips changed during this request. Refresh after payroll has finished recalculating.');
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Phase 3 W11 Stage C — kick off the bulk-payslips zip build.
     * Idempotent on the action side; a second click while a build is
     * still running is harmless (per-job idempotence at the storage
     * layer).
     */
    public function buildBulkPdfs(PayrollRun $payrollRun, BuildBulkPayslipsZipAction $action): RedirectResponse
    {
        Gate::authorize('view', $payrollRun);

        try {
            $action->execute($payrollRun);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.payroll-runs.show', $payrollRun->id)
            ->with('success', 'Building bulk payslips ZIP. Refresh in a moment to download.');
    }

    /**
     * Stream the assembled zip back to the user. 404 when the zip
     * hasn't been built (or has been deleted from disk).
     */
    public function downloadBulkPdfs(PayrollRun $payrollRun): BinaryFileResponse
    {
        Gate::authorize('view', $payrollRun);

        return DB::transaction(function () use ($payrollRun): BinaryFileResponse {
            $school = School::current();
            abort_unless($school !== null && (int) $payrollRun->school_id === $school->id, 404);
            app(OrganisationCurrency::class)->lock($school->id);
            $current = PayrollRun::query()->where('school_id', $school->id)->lockForUpdate()->findOrFail($payrollRun->id);
            abort_unless(app(BuildBulkPayslipsZipAction::class)->hasDownloadableZip($current), 404, 'A current bulk payslips ZIP is not available.');

            $filename = sprintf('payslips-%s.zip', $current->policy_snapshot['period']['code'] ?? $current->payPeriod?->code ?? ('run'.$current->id));

            return response()->download((string) Storage::path((string) $current->bulk_pdf_zip_path), $filename);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function serialiseRun(PayrollRun $run): array
    {
        $period = $run->payPeriod;
        $snapshot = $run->policy_snapshot['period'] ?? [];

        return [
            'id' => $run->id,
            'currency' => $run->currency,
            'currency_display' => $run->policy_snapshot['currency_display'] ?? CurrencyFormatter::display(),
            'status' => $run->status,
            'is_locked' => $run->isLocked(),
            'is_current' => $run->isCurrentCalculation(),
            'calculation_revision' => $run->calculation_revision,
            'calculation_error' => $run->calculation_error,
            'total_employees' => $run->total_employees,
            'total_employee_deductions_centavos' => $run->total_employee_deductions_centavos,
            'total_employer_contributions_centavos' => $run->total_employer_contributions_centavos,
            'total_net_pay_centavos' => $run->total_net_pay_centavos,
            'started_at' => $run->started_at?->toIso8601String(),
            'computed_at' => $run->computed_at?->toIso8601String(),
            'submitted_at' => $run->submitted_at?->toIso8601String(),
            'approved_at' => $run->approved_at?->toIso8601String(),
            'posted_at' => $run->posted_at?->toIso8601String(),
            'voided_at' => $run->voided_at?->toIso8601String(),
            'created_at' => $run->created_at?->toIso8601String(),
            'bulk_pdf_built_at' => $run->bulk_pdf_built_at?->toIso8601String(),
            'has_bulk_pdf' => $run->bulk_pdf_zip_path !== null && app(BuildBulkPayslipsZipAction::class)->hasDownloadableZip($run),
            // Phase 5 Slice 3 — whether the run reached the general ledger.
            // A posted run WITHOUT an entry is a real state, not an error:
            // the ledger posting is refused when the accounting period is
            // closed, and payroll is deliberately not blocked on that. The
            // UI needs to say so rather than imply the books are up to date.
            'ledger_posted_at' => $run->ledger_posted_at?->toIso8601String(),
            'journal_entry' => $run->journalEntry ? [
                'id' => $run->journalEntry->id,
                'entry_number' => $run->journalEntry->entry_number,
            ] : null,
            'pay_period' => $period ? [
                'id' => $period->id,
                'code' => $snapshot['code'] ?? $period->code,
                'frequency' => $snapshot['frequency'] ?? $period->frequency,
                'start_date' => isset($snapshot['start_date']) ? CarbonImmutable::parse($snapshot['start_date'])->toDateString() : $period->start_date->toDateString(),
                'end_date' => isset($snapshot['end_date']) ? CarbonImmutable::parse($snapshot['end_date'])->toDateString() : $period->end_date->toDateString(),
                'cutoff_date' => array_key_exists('cutoff_date', $snapshot) ? ($snapshot['cutoff_date'] === null ? null : CarbonImmutable::parse($snapshot['cutoff_date'])->toDateString()) : $period->cutoff_date?->toDateString(),
                'revision' => $run->pay_period_revision,
            ] : null,
            // Phase A.2: User relation now points at pas_users (column `name`).
            'submitted_by' => $run->submittedBy ? [
                'id' => $run->submittedBy->id,
                'name' => $run->submittedBy->name,
            ] : null,
            'approved_by' => $run->approvedBy ? [
                'id' => $run->approvedBy->id,
                'name' => $run->approvedBy->name,
            ] : null,
            'posted_by' => $run->postedBy ? [
                'id' => $run->postedBy->id,
                'name' => $run->postedBy->name,
            ] : null,
            'voided_by' => $run->voidedBy ? [
                'id' => $run->voidedBy->id,
                'name' => $run->voidedBy->name,
            ] : null,
        ];
    }
}
