<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Payroll\CreatePayPeriodAction;
use App\Actions\Payroll\UpdatePayPeriodDatesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePayPeriodRequest;
use App\Http\Requests\Admin\UpdatePayPeriodDatesRequest;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class PayPeriodController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', PayPeriod::class);

        $periods = PayPeriod::query()
            ->with('payrollRuns:id,school_id,pay_period_id,status,voided_at')
            ->orderByDesc('start_date')
            ->limit(100)
            ->get()
            ->map(fn (PayPeriod $period): array => $this->serialisePeriod($period));

        return Inertia::render('admin/pay-periods/index', [
            'periods' => $periods->all(),
            'can' => [
                'create' => Gate::allows('create', PayPeriod::class),
                // Instance-level ability; the policy check is role-only, so a
                // blank model is enough to resolve button visibility.
                'update' => Gate::allows('update', PayPeriod::make()),
                'editDates' => Gate::allows('editDates', new PayPeriod),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', PayPeriod::class);

        return Inertia::render('admin/pay-periods/create');
    }

    public function store(StorePayPeriodRequest $request, CreatePayPeriodAction $action): RedirectResponse
    {
        Gate::authorize('create', PayPeriod::class);

        $period = $action->execute($request->validated());

        return redirect()
            ->route('admin.pay-periods.index')
            ->with('success', sprintf('Pay period %s created.', $period->code));
    }

    public function updateDates(UpdatePayPeriodDatesRequest $request, PayPeriod $payPeriod, UpdatePayPeriodDatesAction $action): RedirectResponse
    {
        Gate::authorize('editDates', $payPeriod);
        $data = $request->validated();

        try {
            $action->execute($payPeriod, $request->safe()->only(['start_date', 'end_date', 'cutoff_date']), (int) $request->user()?->id, $data['reason'], (int) $data['revision']);
        } catch (DomainException $e) {
            return back()->withErrors(['dates' => $e->getMessage()]);
        }

        return redirect()->route('admin.pay-periods.index')
            ->with('success', 'Payroll dates saved. Affected runs must finish recalculating before approval.');
    }

    /** @return array<string, mixed> */
    private function serialisePeriod(PayPeriod $period): array
    {
        $runs = $period->payrollRuns;
        $blocking = $runs->reject(fn (PayrollRun $run): bool => $run->isMutable());
        $summarise = static fn (PayrollRun $run): array => ['id' => $run->id, 'status' => $run->status];

        return [
            'id' => $period->id,
            'code' => $period->code,
            'frequency' => $period->frequency,
            'start_date' => $period->start_date->toDateString(),
            'end_date' => $period->end_date->toDateString(),
            'cutoff_date' => $period->cutoff_date?->toDateString(),
            'status' => $period->status,
            'revision' => $period->revision,
            'date_edit' => [
                'allowed' => Gate::allows('editDates', $period) && $blocking->isEmpty(),
                'affected_runs' => $runs->map($summarise)->values()->all(),
                'blocking_runs' => $blocking->map($summarise)->values()->all(),
                'blocked_reason' => $blocking->isEmpty() ? null : 'Dates cannot change while a related run is computing, awaiting approval, approved, posted or voided.',
            ],
        ];
    }

    /**
     * Manually override a period's status (draft / open / closed). This is a
     * deliberate admin escape hatch — the PayrollRunObserver keeps status in
     * sync automatically, but an operator can still correct it by hand.
     */
    public function update(Request $request, PayPeriod $payPeriod): RedirectResponse
    {
        Gate::authorize('update', $payPeriod);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(PayPeriod::STATUSES)],
        ]);

        $payPeriod->update($data);

        return redirect()
            ->route('admin.pay-periods.index')
            ->with('success', sprintf(
                'Pay period %s set to %s.',
                $payPeriod->code,
                $data['status'],
            ));
    }
}
