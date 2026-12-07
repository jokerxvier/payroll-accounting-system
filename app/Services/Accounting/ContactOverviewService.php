<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\User;
use App\Repositories\Contracts\ContactOverviewRepositoryInterface;
use App\Services\SchoolLogo;
use App\Support\ContactReturnUrl;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Collection;
use stdClass;

final class ContactOverviewService
{
    public function __construct(
        private readonly ContactOverviewRepositoryInterface $repository,
        private readonly Gate $gate,
        private readonly SchoolLogo $logos,
    ) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function build(Contact $contact, array $input, User $user): array
    {
        $school = School::current();
        abort_unless($school instanceof School && $school->id === $contact->school_id, 404);
        $today = CarbonImmutable::today();
        $filters = [];
        foreach (['tab', 'category', 'search', 'status', 'email', 'sort', 'direction'] as $key) {
            $filters[$key] = (string) ($input[$key] ?? '');
        }
        $contact = $this->repository->loadContact($contact, $filters['tab'] === 'details');
        $invoices = $this->repository->invoiceTotals($contact, $school->base_currency, $today);
        $payments = $this->repository->paymentTotals($contact, $school->base_currency);
        $credits = $this->repository->creditTotals($contact, $school->base_currency);
        $customer = $this->sideSummary($invoices->get(Invoice::TYPE_SALES), $payments->get(Payment::TYPE_RECEIPT));
        $supplier = $this->sideSummary($invoices->get(Invoice::TYPE_PURCHASE), $payments->get(Payment::TYPE_DISBURSEMENT));
        $customer['available_credit_centavos'] = $credits->get('available_centavos', 0);
        $customer['has_history'] = $customer['has_history'] || $credits->get('history_count', 0) > 0;
        $accounts = $this->repository->accounts($contact);
        $update = $this->gate->allows('update', $contact);
        $createInvoice = $contact->is_active && $this->gate->allows('create', Invoice::class);
        $createPayment = $contact->is_active && $this->gate->allows('create', Payment::class);
        $canStatements = $this->gate->allows('viewAny', ContactStatement::class);

        return [
            'contact' => [
                ...$contact->only(['id', 'code', 'name', 'is_customer', 'is_supplier', 'tin', 'email', 'phone', 'address', 'receivable_account_id', 'payable_account_id', 'lms_student_id', 'is_active', 'notes']),
                'receivable_account' => $contact->receivableAccount?->only(['id', 'code', 'name']),
                'payable_account' => $contact->payableAccount?->only(['id', 'code', 'name']),
                'can' => ['update' => $update, 'delete' => ! $customer['has_history'] && ! $supplier['has_history'] && $this->gate->allows('delete', $contact)],
            ],
            'currency' => $school->base_currency,
            'currency_display' => $school->currency_display,
            'filters' => $filters,
            'summary' => ['customer' => $customer, 'supplier' => $supplier, 'pending_send_count' => (int) ($invoices->get(Invoice::TYPE_SALES)->pending_send_count ?? 0)],
            'cashflow' => $filters['tab'] === 'activity' ? $this->monthlyCashflow($contact, $school->base_currency, $today) : [],
            'activity' => $filters['tab'] === 'activity' ? $this->repository->activity($contact, $filters)->through(fn (Invoice|Payment|CreditNote $row): array => $this->activityRow($row)) : null,
            'documents' => $filters['tab'] === 'documents' ? $this->repository->documents($contact, $filters['search'])->through(fn (stdClass $row): array => $this->documentRow($row)) : null,
            'students' => $filters['tab'] === 'details' ? $contact->students->map(fn ($student): array => $student->only(['id', 'student_name', 'relationship', 'is_primary_payer'])) : [],
            'accounts' => [
                'receivable' => $this->effectiveAccount($accounts, $contact->receivable_account_id, ChartOfAccount::SYSTEM_AR_CONTROL),
                'payable' => $this->effectiveAccount($accounts, $contact->payable_account_id, ChartOfAccount::SYSTEM_AP_CONTROL),
            ],
            'receivableAccountOptions' => $update ? $accounts->where('is_active', true)->where('type', ChartOfAccount::TYPE_ASSET)->map(fn (ChartOfAccount $account): array => $account->only(['id', 'code', 'name', 'type']))->values() : [],
            'payableAccountOptions' => $update ? $accounts->where('is_active', true)->where('type', ChartOfAccount::TYPE_LIABILITY)->map(fn (ChartOfAccount $account): array => $account->only(['id', 'code', 'name', 'type']))->values() : [],
            'back_url' => ContactReturnUrl::resolve(is_string($input['return_to'] ?? null) ? $input['return_to'] : null),
            'branding' => ['logo_missing' => $this->logos->dataUri($school) === null, 'can_manage' => $user->hasAnyRole(['platform-admin', 'super-admin'])],
            'warnings' => $this->repository->hasCurrencyMismatch($contact, $school->base_currency)
                ? ['Some records use a different currency. Summary balances and the chart include only '.$school->base_currency.'; review each record before relying on these totals.'] : [],
            'can' => [
                'update' => $update,
                'create_invoice' => $createInvoice && $contact->is_customer,
                'create_bill' => $createInvoice && $contact->is_supplier,
                'receive_payment' => $createPayment && $contact->is_customer,
                'make_payment' => $createPayment && $contact->is_supplier,
                'customer_statement' => $canStatements && $contact->is_customer,
                'supplier_statement' => $canStatements && $contact->is_supplier,
            ],
        ];
    }

    /** @return array{has_history: bool, outstanding_centavos: int, overdue_centavos: int, advance_centavos: int, available_credit_centavos: int} */
    private function sideSummary(?stdClass $invoices, ?stdClass $payments): array
    {
        return [
            'has_history' => (int) ($invoices->history_count ?? 0) > 0 || (int) ($payments->history_count ?? 0) > 0,
            'outstanding_centavos' => (int) ($invoices->outstanding_centavos ?? 0),
            'overdue_centavos' => (int) ($invoices->overdue_centavos ?? 0),
            'advance_centavos' => (int) ($payments->advance_centavos ?? 0),
            'available_credit_centavos' => 0,
        ];
    }

    /** @return list<array{month: string, label: string, receipts_centavos: int, payments_centavos: int}> */
    private function monthlyCashflow(Contact $contact, string $currency, CarbonImmutable $today): array
    {
        $start = $today->startOfMonth()->subMonths(11);
        $totals = $this->repository->cashflow($contact, $currency, $start, $today);
        $months = [];
        for ($month = 0; $month < 12; $month++) {
            $date = $start->addMonths($month);
            $rows = $totals->where('month', $date->format('Y-m'));
            $months[] = [
                'month' => $date->format('Y-m'), 'label' => $date->format('M Y'),
                'receipts_centavos' => (int) ($rows->firstWhere('type', Payment::TYPE_RECEIPT)->amount_centavos ?? 0),
                'payments_centavos' => (int) ($rows->firstWhere('type', Payment::TYPE_DISBURSEMENT)->amount_centavos ?? 0),
            ];
        }

        return $months;
    }

    /** @param Collection<int, ChartOfAccount> $accounts
     * @return array<string, mixed>|null
     */
    private function effectiveAccount(Collection $accounts, ?int $override, string $systemCode): ?array
    {
        $account = ($override === null ? null : $accounts->firstWhere('id', $override)) ?? $accounts->firstWhere('system_code', $systemCode);

        return $account?->only(['id', 'code', 'name']);
    }

    /** @return array<string, mixed> */
    private function activityRow(Invoice|Payment|CreditNote $record): array
    {
        $base = ['id' => $record->id, 'currency' => $record->currency, 'status' => $record->status, 'reference' => null, 'due_date' => null, 'paid_centavos' => 0, 'credited_centavos' => 0, 'due_centavos' => 0, 'sent_at' => null, 'sent_to' => null, 'can_send' => false, 'payment_type' => null];
        if ($record instanceof Invoice) {
            return [...$base, 'kind' => $record->isSales() ? 'invoice' : 'bill', 'number' => $record->number ?? 'Draft #'.$record->id, 'reference' => $record->reference,
                'date' => $record->issue_date->toDateString(), 'due_date' => $record->due_date?->toDateString(),
                'total_centavos' => $record->total_centavos, 'paid_centavos' => $record->amount_paid_centavos, 'credited_centavos' => $record->amount_credited_centavos ?? 0,
                'due_centavos' => $record->isIssued() ? $record->balanceDue()->centavos() : 0,
                'sent_at' => $record->sent_at?->toIso8601String(), 'sent_to' => $record->sent_to,
                'can_send' => $record->isSales() && $record->isIssued() && $this->gate->allows('send', $record), 'url' => route('admin.invoices.show', $record, false)];
        }
        if ($record instanceof Payment) {
            return [...$base, 'kind' => 'payment', 'number' => $record->reference ?: 'PAY-'.$record->id, 'reference' => $record->reference,
                'date' => $record->payment_date->toDateString(), 'total_centavos' => $record->amount_centavos, 'paid_centavos' => $record->isPosted() ? $record->allocated_centavos : 0,
                'payment_type' => $record->type, 'url' => route('admin.payments.show', $record, false)];
        }
        $allocated = (int) $record->getAttribute('effective_allocated_centavos');

        return [...$base, 'kind' => 'credit', 'number' => $record->number, 'date' => $record->issue_date->toDateString(), 'total_centavos' => $record->total_centavos,
            'credited_centavos' => $record->isApproved() ? $allocated : 0, 'due_centavos' => $record->isApproved() ? $record->total_centavos - $allocated : 0,
            'url' => route('admin.credit-notes.show', $record, false)];
    }

    /** @return array<string, mixed> */
    private function documentRow(stdClass $row): array
    {
        $id = (int) $row->entity_id;
        [$url, $pdf, $xlsx] = match ($row->kind) {
            'invoice', 'bill' => [route('admin.invoices.show', $id, false), route('admin.invoices.print', $id, false), null],
            'credit_note' => [route('admin.credit-notes.show', $id, false), route('admin.credit-notes.pdf', $id, false), null],
            'payment_ack' => [route('admin.payments.show', $id, false), route('admin.payments.acknowledgement.pdf', $id, false), null],
            default => [route('admin.reports.contact-statements.show', $id, false), route('admin.reports.contact-statements.download', [$id, 'pdf'], false), route('admin.reports.contact-statements.download', [$id, 'xlsx'], false)],
        };

        return ['id' => $row->kind.'-'.$row->id, 'kind' => $row->kind, 'number' => $row->number, 'date' => CarbonImmutable::parse($row->date)->toDateString(), 'status' => $row->status, 'url' => $url, 'pdf_url' => $pdf, 'xlsx_url' => $xlsx];
    }
}
