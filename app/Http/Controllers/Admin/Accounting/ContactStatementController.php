<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Actions\Accounting\SaveContactStatement;
use App\Actions\Accounting\SendContactStatementEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ContactStatementRequest;
use App\Http\Requests\Admin\Accounting\SendContactStatementRequest;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementDelivery;
use App\Models\Pas\School;
use App\Services\Accounting\ContactStatementDocuments;
use App\Services\Accounting\Reports\ContactStatementService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ContactStatementController extends Controller
{
    public function index(ContactStatementRequest $request, ContactStatementService $service): Response
    {
        $school = $this->school();
        $contact = $request->filled('contact_id') ? Contact::query()->where('school_id', $school->id)->findOrFail($request->integer('contact_id')) : null;
        $type = $request->string('type')->toString();
        $from = $request->string('from')->toString();
        $to = $request->string('to')->toString();
        $preview = null;
        if ($contact !== null) {
            try {
                $preview = $service->build($contact, $type, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
            } catch (DomainException $exception) {
                throw ValidationException::withMessages(['contact_id' => $exception->getMessage()]);
            }
        }

        return Inertia::render('admin/accounting/reports/contact-statements/index', [
            'today' => CarbonImmutable::today()->toDateString(),
            'filters' => ['contact_id' => $contact?->id, 'type' => $type, 'from' => $from, 'to' => $to],
            'contactOptions' => Contact::query()->where('school_id', $school->id)
                ->where(fn ($query) => $query->where('is_customer', true)->orWhere('is_supplier', true))
                ->orderBy('name')->get(['id', 'name', 'tin', 'is_customer', 'is_supplier', 'is_active']),
            'preview' => $preview,
            'saved_statements' => ContactStatement::query()->where('school_id', $school->id)
                ->when($contact !== null, fn ($query) => $query->where('contact_id', $contact?->id))
                ->where('type', $type)->with('issuedBy:id,name')->latest('id')->paginate(20)->withQueryString()
                ->through(fn (ContactStatement $statement): array => $this->summary($statement)),
            'can' => ['save' => Gate::allows('create', ContactStatement::class)],
        ]);
    }

    public function store(ContactStatementRequest $request, SaveContactStatement $action): RedirectResponse
    {
        $contact = Contact::query()->where('school_id', $this->school()->id)->findOrFail($request->integer('contact_id'));
        try {
            $statement = $action->execute(
                $contact, $request->string('type')->toString(),
                CarbonImmutable::parse($request->string('from')->toString()), CarbonImmutable::parse($request->string('to')->toString()),
                (int) $request->user()?->id, $request->string('preview_fingerprint')->toString(), $request->string('creation_key')->toString(),
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['statement' => $exception->getMessage()]);
        }

        return redirect()->route('admin.reports.contact-statements.show', $statement)->with('success', 'Statement saved. Its PDF and Excel copies will retain these figures.');
    }

    public function show(ContactStatement $statement): Response
    {
        abort_unless($statement->school_id === $this->school()->id, 404);
        Gate::authorize('view', $statement);
        $statement->load(['issuedBy:id,name', 'contact:id,email']);

        return Inertia::render('admin/accounting/reports/contact-statements/show', [
            'statement' => [
                ...$this->summary($statement), 'currency' => $statement->currency, 'currency_display' => $statement->currency_display,
                'snapshot' => $statement->snapshot, 'recipient_email' => $statement->contact?->email,
                'deliveries' => ContactStatementDelivery::query()->where('school_id', $statement->school_id)
                    ->where('contact_statement_id', $statement->id)->latest('id')->limit(10)->get()
                    ->map(fn (ContactStatementDelivery $delivery): array => [
                        'id' => $delivery->id, 'recipient' => $delivery->recipient, 'status' => $delivery->status,
                        'queued_at' => $delivery->queued_at->toIso8601String(), 'attempted_at' => $delivery->attempted_at?->toIso8601String(),
                        'sent_at' => $delivery->sent_at?->toIso8601String(), 'failed_at' => $delivery->failed_at?->toIso8601String(),
                        'last_error' => $delivery->last_error,
                    ]),
            ],
            'can' => ['save' => Gate::allows('create', ContactStatement::class), 'download' => Gate::allows('download', $statement), 'send' => Gate::allows('send', $statement)],
        ]);
    }

    public function send(SendContactStatementRequest $request, ContactStatement $statement, SendContactStatementEmail $action): RedirectResponse
    {
        abort_unless($statement->school_id === $this->school()->id, 404);
        Gate::authorize('send', $statement);
        try {
            $delivery = $action->execute($statement, $request->string('email')->toString(), (int) $request->user()?->id, $request->string('idempotency_key')->toString());
        } catch (DomainException $exception) {
            return back()->withErrors(['statement' => $exception->getMessage()]);
        }
        if ($delivery->status === ContactStatementDelivery::STATUS_FAILED) {
            return back()->withErrors(['statement' => $delivery->last_error ?? 'The statement could not be sent.']);
        }

        return back()->with('success', $delivery->status === ContactStatementDelivery::STATUS_SENT ? 'Statement email sent.' : 'Statement email queued.');
    }

    public function download(ContactStatement $statement, string $format, ContactStatementDocuments $documents): HttpResponse|RedirectResponse
    {
        abort_unless($statement->school_id === $this->school()->id, 404);
        Gate::authorize('download', $statement);
        try {
            return $documents->download($statement, $format);
        } catch (DomainException $exception) {
            return redirect()->route('admin.reports.contact-statements.show', $statement)->with('error', $exception->getMessage());
        }
    }

    private function school(): School
    {
        $school = School::current();
        abort_unless($school instanceof School, 404);

        return $school;
    }

    /** @return array<string, mixed> */
    private function summary(ContactStatement $statement): array
    {
        return [
            'id' => $statement->id, 'number' => $statement->number, 'type' => $statement->type,
            'from' => $statement->from_date->toDateString(), 'to' => $statement->to_date->toDateString(),
            'issued_at' => $statement->issued_at->toIso8601String(), 'issued_by' => $statement->issuedBy?->name,
            'contact_name' => $statement->snapshot['contact']['name'],
        ];
    }
}
