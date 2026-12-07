<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Actions\Accounting\ApplyCreditNote;
use App\Actions\Accounting\ApproveCreditNote;
use App\Actions\Accounting\CreateCreditNoteDraft;
use App\Actions\Accounting\ReverseCreditNoteAllocation;
use App\Actions\Accounting\SendCreditNoteEmail;
use App\Actions\Accounting\UpdateCreditNoteDraft;
use App\Actions\Accounting\VoidAndReissueCreditNote;
use App\Actions\Accounting\VoidCreditNote;
use App\Exceptions\ClosedAccountingPeriodException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\CreditNoteRequest;
use App\Http\Requests\Admin\Accounting\CreditNoteTransitionRequest;
use App\Http\Requests\Admin\Accounting\ReissueCreditNoteRequest;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\Invoice;
use App\Services\Accounting\CreditNotePdf;
use App\Services\Accounting\CreditNoteReissueRules;
use App\Services\Accounting\CreditNoteView;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class CreditNoteController extends Controller
{
    public function __construct(private readonly CreditNoteView $view) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', CreditNote::class);
        $search = mb_substr(trim($request->string('search')->toString()), 0, 120);
        $status = $request->string('status')->toString();
        $notes = CreditNote::query()->with(['contact', 'sourceInvoice', 'allocations'])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('number', 'like', '%'.$search.'%')->orWhereHas('contact', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))))
            ->when(in_array($status, ['draft', 'approved', 'voided'], true), fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString()->through(fn (CreditNote $note): array => $this->view->row($note));

        return Inertia::render('admin/accounting/credit-notes/index', ['credit_notes' => $notes, 'filters' => ['search' => $search, 'status' => $status], 'can' => ['create' => Gate::allows('create', CreditNote::class)]]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        Gate::authorize('create', CreditNote::class);
        $source = Invoice::query()->findOrFail($request->integer('source_invoice_id'));
        try {
            return Inertia::render('admin/accounting/credit-notes/create', ['source_invoice' => $this->view->source($source), 'today' => now()->toDateString()]);
        } catch (DomainException $error) {
            return redirect()->route('admin.invoices.show', $source)->with('error', $error->getMessage());
        }
    }

    public function store(CreditNoteRequest $request, CreateCreditNoteDraft $action): RedirectResponse
    {
        Gate::authorize('create', CreditNote::class);
        try {
            $note = $action->execute(Invoice::query()->findOrFail($request->integer('source_invoice_id')), $request->creditData(), (int) $request->user()?->id);
        } catch (DomainException $error) {
            return back()->withInput()->withErrors(['credit_note' => $error->getMessage()]);
        }

        return redirect()->route('admin.credit-notes.show', $note)->with('success', 'Credit note draft saved for review.');
    }

    public function show(CreditNote $creditNote): Response
    {
        Gate::authorize('view', $creditNote);
        $targets = Invoice::query()->ofType(Invoice::TYPE_SALES)->outstanding()->where('contact_id', $creditNote->contact_id)->where('currency', $creditNote->currency)
            ->whereHas('journalEntry', fn ($query) => $query->whereNull('reversed_at')->whereHas('lines', fn ($query) => $query->where('line_number', 1)->where('account_id', $creditNote->receivable_account_id)))
            ->orderBy('issue_date')->limit(100)->get()->map(fn (Invoice $invoice): array => ['id' => $invoice->id, 'number' => $invoice->number, 'issue_date' => $invoice->issue_date->toDateString(), 'balance_due_centavos' => $invoice->balanceDue()->centavos()]);

        return Inertia::render('admin/accounting/credit-notes/show', ['credit_note' => $this->view->detail($creditNote), 'eligible_invoices' => $targets, 'today' => now()->toDateString()]);
    }

    public function edit(CreditNote $creditNote): Response|RedirectResponse
    {
        Gate::authorize('update', $creditNote);
        abort_unless($creditNote->isDraft(), 409);
        try {
            return Inertia::render('admin/accounting/credit-notes/edit', ['source_invoice' => $this->view->source($creditNote->sourceInvoice()->firstOrFail()), 'credit_note' => $this->view->detail($creditNote), 'today' => now()->toDateString()]);
        } catch (DomainException $error) {
            return back()->withErrors(['credit_note' => $error->getMessage()]);
        }
    }

    public function update(CreditNoteRequest $request, CreditNote $creditNote, UpdateCreditNoteDraft $action): RedirectResponse
    {
        Gate::authorize('update', $creditNote);
        abort_unless($creditNote->source_invoice_id === $request->integer('source_invoice_id'), 422);
        try {
            $action->execute($creditNote, $request->creditData(), $request->integer('revision'));
        } catch (DomainException $error) {
            return back()->withInput()->withErrors(['credit_note' => $error->getMessage()]);
        }

        return redirect()->route('admin.credit-notes.show', $creditNote)->with('success', 'Credit note draft updated.');
    }

    public function approve(CreditNoteTransitionRequest $request, CreditNote $creditNote, ApproveCreditNote $action): RedirectResponse
    {
        Gate::authorize('approve', $creditNote);
        try {
            $action->execute($creditNote, (int) $request->user()?->id, $request->integer('revision'));
        } catch (DomainException|ClosedAccountingPeriodException $error) {
            return back()->withErrors(['credit_note' => $error->getMessage()]);
        }

        return back()->with('success', 'Credit note approved and issued.');
    }

    public function allocate(CreditNoteTransitionRequest $request, CreditNote $creditNote, ApplyCreditNote $action): RedirectResponse
    {
        Gate::authorize('allocate', $creditNote);
        $this->assertRevision($request, $creditNote);
        try {
            $action->execute($creditNote, Invoice::query()->findOrFail($request->integer('invoice_id')), $request->integer('amount_centavos'), CarbonImmutable::parse($request->string('allocation_date')->toString()), (int) $request->user()?->id);
        } catch (DomainException|ClosedAccountingPeriodException $error) {
            return back()->withErrors(['credit_note' => $error->getMessage()]);
        }

        return back()->with('success', 'Credit applied to the selected invoice.');
    }

    public function reverseAllocation(CreditNoteTransitionRequest $request, CreditNote $creditNote, CreditNoteAllocation $creditNoteAllocation, ReverseCreditNoteAllocation $action): RedirectResponse
    {
        Gate::authorize('reverseAllocation', $creditNote);
        $this->assertRevision($request, $creditNote);
        abort_unless($creditNoteAllocation->credit_note_id === $creditNote->id, 404);
        try {
            $action->execute($creditNote, $creditNoteAllocation, CarbonImmutable::parse($request->string('reversal_date')->toString()), $request->string('reason')->toString(), (int) $request->user()?->id);
        } catch (DomainException|ClosedAccountingPeriodException $error) {
            return back()->withErrors(['credit_note' => $error->getMessage()]);
        }

        return back()->with('success', 'Credit application reversed; the amount is available to use again.');
    }

    public function void(CreditNoteTransitionRequest $request, CreditNote $creditNote, VoidCreditNote $action): RedirectResponse
    {
        Gate::authorize('void', $creditNote);
        $this->assertRevision($request, $creditNote);
        try {
            $action->execute($creditNote, (int) $request->user()?->id, $request->string('reason')->toString(), CarbonImmutable::parse($request->string('void_date')->toString()));
        } catch (DomainException|ClosedAccountingPeriodException $error) {
            return back()->withErrors(['credit_note' => $error->getMessage()]);
        }

        return back()->with('success', 'Credit note cancelled; its history is retained.');
    }

    public function reissue(CreditNote $creditNote, CreditNoteReissueRules $rules): Response|RedirectResponse
    {
        Gate::authorize('reissue', $creditNote);
        Gate::authorize('create', CreditNote::class);
        Gate::authorize('void', $creditNote);
        if (($refusal = $rules->refusal($creditNote)) !== null) {
            return redirect()->route('admin.credit-notes.show', $creditNote)->with('error', $refusal);
        }

        return Inertia::render('admin/accounting/credit-notes/reissue', [
            'source_invoice' => $this->view->source($creditNote->sourceInvoice()->firstOrFail(), $creditNote),
            'credit_note' => $this->view->detail($creditNote), 'today' => now()->toDateString(), 'reissuing' => true,
        ]);
    }

    public function storeReissue(ReissueCreditNoteRequest $request, CreditNote $creditNote, VoidAndReissueCreditNote $action): RedirectResponse
    {
        try {
            $replacement = $action->execute($creditNote, $request->creditData(), (int) $request->user()?->id, $request->integer('revision'), $request->string('reissue_reason')->toString(), CarbonImmutable::parse($request->string('void_date')->toString()));
        } catch (DomainException|ClosedAccountingPeriodException $error) {
            return back()->withInput()->withErrors(['credit_note' => $error->getMessage()]);
        }

        return redirect()->route('admin.credit-notes.show', $replacement)->with('success', 'Original credit voided and replacement draft created. Review and approve it before issuing.');
    }

    public function send(CreditNoteTransitionRequest $request, CreditNote $creditNote, SendCreditNoteEmail $action): RedirectResponse
    {
        Gate::authorize('send', $creditNote);
        $this->assertRevision($request, $creditNote);
        try {
            $delivery = $action->execute($creditNote, $request->string('email')->toString(), (int) $request->user()?->id, $request->string('idempotency_key')->toString());
        } catch (DomainException $error) {
            return back()->withErrors(['credit_note' => $error->getMessage()]);
        }
        if ($delivery->status === 'failed') {
            return back()->withErrors(['email' => 'Email delivery failed. Close and reopen Send email to start another attempt.']);
        }

        return back()->with('success', $delivery->status === 'sent' ? 'Credit note email sent.' : 'Credit note email queued.');
    }

    public function pdf(CreditNote $creditNote, CreditNotePdf $pdf): \Illuminate\Http\Response
    {
        Gate::authorize('download', $creditNote);

        return $pdf->download($creditNote);
    }

    private function assertRevision(CreditNoteTransitionRequest $request, CreditNote $note): void
    {
        if ($note->revision !== $request->integer('revision')) {
            throw ValidationException::withMessages(['revision' => 'This credit note changed. Reload before continuing.']);
        }
    }
}
