<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\Payment;
use App\Repositories\Contracts\ContactOverviewRepositoryInterface;
use App\Support\DayBoundary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class EloquentContactOverviewRepository implements ContactOverviewRepositoryInterface
{
    public function loadContact(Contact $contact, bool $students): Contact
    {
        $relations = [
            'receivableAccount' => fn ($query) => $query->where('school_id', $contact->school_id),
            'payableAccount' => fn ($query) => $query->where('school_id', $contact->school_id),
        ];
        if ($students) {
            $relations['students'] = fn ($query) => $query->where('school_id', $contact->school_id)->orderBy('student_name')->orderBy('id');
        }

        return $contact->load($relations);
    }

    /** @return Collection<string, stdClass> */
    public function invoiceTotals(Contact $contact, string $currency, CarbonImmutable $today): Collection
    {
        $issued = implode(',', array_fill(0, count(Invoice::ISSUED_STATUSES), '?'));
        $due = '(total_centavos - amount_paid_centavos - COALESCE(amount_credited_centavos, 0))';

        return $this->invoices($contact)->toBase()->select('type')
            ->selectRaw('COUNT(*) as history_count')
            ->selectRaw("SUM(CASE WHEN currency = ? AND status IN ($issued) THEN $due ELSE 0 END) as outstanding_centavos", [$currency, ...Invoice::ISSUED_STATUSES])
            ->selectRaw("SUM(CASE WHEN currency = ? AND status IN ($issued) AND due_date < ? THEN $due ELSE 0 END) as overdue_centavos", [$currency, ...Invoice::ISSUED_STATUSES, DayBoundary::start($today)])
            ->selectRaw("SUM(CASE WHEN type = ? AND status IN ($issued) AND sent_at IS NULL THEN 1 ELSE 0 END) as pending_send_count", [Invoice::TYPE_SALES, ...Invoice::ISSUED_STATUSES])
            ->groupBy('type')->get()->keyBy('type');
    }

    /** @return Collection<string, stdClass> */
    public function paymentTotals(Contact $contact, string $currency): Collection
    {
        return $this->payments($contact)->toBase()->select('type')
            ->selectRaw('COUNT(*) as history_count')
            ->selectRaw('SUM(CASE WHEN currency = ? AND status = ? THEN amount_centavos - allocated_centavos ELSE 0 END) as advance_centavos', [$currency, Payment::STATUS_POSTED])
            ->groupBy('type')->get()->keyBy('type');
    }

    /** @return Collection<string, int> */
    public function creditTotals(Contact $contact, string $currency): Collection
    {
        $notes = $this->credits($contact);
        $history = $notes->count();
        $total = (int) (clone $notes)->where('currency', $currency)->where('status', CreditNote::STATUS_APPROVED)->sum('total_centavos');
        $allocated = (int) DB::table('pas_credit_note_allocations as allocations')
            ->join('pas_credit_notes as notes', 'notes.id', '=', 'allocations.credit_note_id')
            ->where('allocations.school_id', $contact->school_id)->where('notes.school_id', $contact->school_id)
            ->where('notes.contact_id', $contact->id)->where('notes.currency', $currency)->where('allocations.currency', $currency)
            ->where('notes.status', CreditNote::STATUS_APPROVED)->whereNull('allocations.reversal_date')->sum('allocations.amount_centavos');

        return collect(['history_count' => $history, 'available_centavos' => $total - $allocated]);
    }

    /** @return Collection<int, stdClass> */
    public function cashflow(Contact $contact, string $currency, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->payments($contact)->where('currency', $currency)->where('status', Payment::STATUS_POSTED)
            ->where('payment_date', '>=', DayBoundary::start($from))->where('payment_date', '<=', DayBoundary::end($to))
            ->toBase()->selectRaw('SUBSTR(payment_date, 1, 7) as month, type, SUM(amount_centavos) as amount_centavos')
            ->groupByRaw('SUBSTR(payment_date, 1, 7), type')->get();
    }

    /** @param array<string, string> $filters
     * @return LengthAwarePaginator<int, Invoice>|LengthAwarePaginator<int, Payment>|LengthAwarePaginator<int, CreditNote>
     */
    public function activity(Contact $contact, array $filters): LengthAwarePaginator
    {
        if ($filters['category'] === 'payments') {
            return $this->payments($contact)->matching($filters['search'])
                ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
                ->orderBy(match ($filters['sort']) {
                    'amount' => 'amount_centavos', 'number' => 'reference', default => 'payment_date'
                }, $filters['direction'])
                ->orderBy('id', $filters['direction'])->paginate(20)->withQueryString();
        }

        if ($filters['category'] === 'credits') {
            return $this->credits($contact)
                ->when($filters['search'] !== '', fn ($query) => $query->where(fn ($query) => $query->where('number', 'like', '%'.$filters['search'].'%')->orWhere('reason', 'like', '%'.$filters['search'].'%')))
                ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
                ->withSum(['allocations as effective_allocated_centavos' => fn ($query) => $query->where('school_id', $contact->school_id)->whereNull('reversal_date')], 'amount_centavos')
                ->orderBy(match ($filters['sort']) {
                    'amount' => 'total_centavos', 'number' => 'number', default => 'issue_date'
                }, $filters['direction'])
                ->orderBy('id', $filters['direction'])->paginate(20)->withQueryString();
        }

        return $this->invoices($contact)->ofType($filters['category'] === 'bills' ? Invoice::TYPE_PURCHASE : Invoice::TYPE_SALES)
            ->matching($filters['search'])
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['email'] === 'pending', fn ($query) => $query->where('type', Invoice::TYPE_SALES)->whereIn('status', Invoice::ISSUED_STATUSES)->whereNull('sent_at'))
            ->orderBy(match ($filters['sort']) {
                'amount' => 'total_centavos', 'number' => 'number', default => 'issue_date'
            }, $filters['direction'])
            ->orderBy('id', $filters['direction'])->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    public function documents(Contact $contact, string $search): LengthAwarePaginator
    {
        $invoices = $this->archiveDocuments($contact, 'invoice', 'pas_invoices')
            ->whereIn('document.status', [...Invoice::ISSUED_STATUSES, Invoice::STATUS_VOIDED])
            ->selectRaw("document.id, CASE WHEN document.type = 'purchase' THEN 'bill' ELSE 'invoice' END as kind, document.number, document.issue_date as date, document.status, document.id as entity_id");
        $credits = $this->archiveDocuments($contact, 'credit_note', 'pas_credit_notes')
            ->whereIn('document.status', [CreditNote::STATUS_APPROVED, CreditNote::STATUS_VOIDED])
            ->selectRaw("document.id, 'credit_note' as kind, document.number, document.issue_date as date, document.status, document.id as entity_id");
        $acks = DB::table('pas_document_archives as archives')
            ->join('pas_payment_acknowledgements as document', 'document.id', '=', 'archives.document_id')
            ->join('pas_payments as payment', 'payment.id', '=', 'document.payment_id')
            ->where('archives.document_type', 'payment_ack')->where('archives.school_id', $contact->school_id)
            ->where('document.school_id', $contact->school_id)->where('payment.school_id', $contact->school_id)->where('payment.contact_id', $contact->id)
            ->selectRaw("document.id, 'payment_ack' as kind, document.number, document.issue_date as date, payment.status, payment.id as entity_id");
        $statements = DB::table('pas_contact_statements as document')
            ->join('pas_contact_statement_archives as archives', 'archives.contact_statement_id', '=', 'document.id')
            ->where('document.school_id', $contact->school_id)->where('archives.school_id', $contact->school_id)->where('document.contact_id', $contact->id)
            ->selectRaw("document.id, 'statement' as kind, document.number, document.issued_at as date, 'saved' as status, document.id as entity_id");

        return DB::query()->fromSub($invoices->unionAll($credits)->unionAll($acks)->unionAll($statements), 'documents')
            ->when($search !== '', fn ($query) => $query->where('number', 'like', '%'.$search.'%'))
            ->orderByDesc('date')->orderBy('kind')->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function hasCurrencyMismatch(Contact $contact, string $currency): bool
    {
        return $this->invoices($contact)->where('currency', '!=', $currency)->exists()
            || $this->payments($contact)->where('currency', '!=', $currency)->exists()
            || $this->credits($contact)->where('currency', '!=', $currency)->exists();
    }

    /** @return Collection<int, ChartOfAccount> */
    public function accounts(Contact $contact): Collection
    {
        return ChartOfAccount::query()->where('school_id', $contact->school_id)
            ->where(fn ($query) => $query->where('is_active', true)
                ->orWhereIn('id', array_filter([$contact->receivable_account_id, $contact->payable_account_id]))
                ->orWhereIn('system_code', [ChartOfAccount::SYSTEM_AR_CONTROL, ChartOfAccount::SYSTEM_AP_CONTROL]))
            ->whereIn('type', [ChartOfAccount::TYPE_ASSET, ChartOfAccount::TYPE_LIABILITY])
            ->orderBy('code')->get(['id', 'code', 'name', 'type', 'system_code', 'is_active']);
    }

    /** @return Builder<Invoice> */
    private function invoices(Contact $contact): Builder
    {
        return Invoice::query()->where('school_id', $contact->school_id)->where('contact_id', $contact->id);
    }

    /** @return Builder<Payment> */
    private function payments(Contact $contact): Builder
    {
        return Payment::query()->where('school_id', $contact->school_id)->where('contact_id', $contact->id);
    }

    /** @return Builder<CreditNote> */
    private function credits(Contact $contact): Builder
    {
        return CreditNote::query()->where('school_id', $contact->school_id)->where('contact_id', $contact->id);
    }

    private function archiveDocuments(Contact $contact, string $type, string $table): QueryBuilder
    {
        return DB::table('pas_document_archives as archives')->join($table.' as document', 'document.id', '=', 'archives.document_id')
            ->where('archives.document_type', $type)->where('archives.school_id', $contact->school_id)
            ->where('document.school_id', $contact->school_id)->where('document.contact_id', $contact->id);
    }
}
