<?php

declare(strict_types=1);

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\ContactStatement;
use App\Models\Pas\ContactStatementArchive;
use App\Models\Pas\ContactStudent;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\DocumentArchive;
use App\Models\Pas\Invoice;
use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-29 12:00:00'));
    $this->contact = Contact::factory()->create(['name' => 'Overview contact', 'is_customer' => true, 'is_supplier' => true]);
    $this->actor = User::factory()->withoutLmsMirror()->create();
    $this->actor->syncRoles(['accountant']);
    $this->actingAs($this->actor);
});

it('shows the contact overview to accounting viewers without creating documents', function (string $role): void {
    $this->actor->syncRoles([$role]);
    $this->get(route('admin.contacts.show', $this->contact))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/accounting/contacts/show', false)->where('contact.name', 'Overview contact')
        ->where('filters.tab', 'activity')->where('can.update', $role !== 'auditor')->where('summary.pending_send_count', 0)
        ->where('summary.customer.outstanding_centavos', 0)->has('cashflow', 12)->where('cashflow.0.month', '2025-12')
        ->where('cashflow.11.month', '2026-11')->where('branding.logo_missing', true)->has('activity.data', 0)->where('documents', null));
    expect(Invoice::count())->toBe(0)->and(DocumentArchive::count())->toBe(0)->and(ContactStatement::count())->toBe(0);
})->with(['accountant', 'payroll-officer', 'super-admin', 'auditor', 'platform-admin']);

it('refuses unauthorised and cross organisation contact views', function (): void {
    $this->actor->syncRoles(['employee']);
    $this->get(route('admin.contacts.show', $this->contact))->assertForbidden();
    $this->actor->syncRoles(['platform-admin']);
    $other = School::factory()->create();
    $foreign = Contact::factory()->create(['school_id' => $other->id]);
    $this->get(route('admin.contacts.show', $foreign))->assertNotFound();
});

it('separates receivables payables credits and advances with due day boundaries', function (): void {
    $invoice = Invoice::factory()->approved(100000, 0)->create(['contact_id' => $this->contact->id, 'amount_paid_centavos' => 30000, 'amount_credited_centavos' => 20000, 'due_date' => '2026-11-28', 'status' => Invoice::STATUS_PARTIALLY_PAID]);
    Invoice::factory()->approved(10000, 0)->create(['contact_id' => $this->contact->id, 'due_date' => '2026-11-29']);
    Invoice::factory()->approved(5000, 0)->create(['contact_id' => $this->contact->id, 'due_date' => '2026-11-01', 'is_opening_item' => true]);
    Invoice::factory()->create(['contact_id' => $this->contact->id, 'total_centavos' => 800000]);
    Invoice::factory()->voided()->create(['contact_id' => $this->contact->id]);
    Invoice::factory()->purchase()->approved(40000, 0)->create(['contact_id' => $this->contact->id, 'amount_paid_centavos' => 10000, 'due_date' => '2026-12-01']);
    Payment::factory()->posted()->create(['contact_id' => $this->contact->id, 'amount_centavos' => 80000, 'allocated_centavos' => 50000]);
    Payment::factory()->disbursement()->posted()->create(['contact_id' => $this->contact->id, 'amount_centavos' => 10000, 'allocated_centavos' => 10000]);
    Payment::factory()->voided()->create(['contact_id' => $this->contact->id]);
    $credit = CreditNote::factory()->forInvoice($invoice)->approved()->create(['total_centavos' => 30000]);
    CreditNoteAllocation::factory()->create(['credit_note_id' => $credit->id, 'invoice_id' => $invoice->id, 'amount_centavos' => 20000]);
    CreditNoteAllocation::factory()->create(['credit_note_id' => $credit->id, 'invoice_id' => $invoice->id, 'amount_centavos' => 5000, 'reversal_date' => '2026-11-28']);
    $this->get(route('admin.contacts.show', $this->contact))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.customer.outstanding_centavos', 65000)->where('summary.customer.overdue_centavos', 55000)
        ->where('summary.customer.advance_centavos', 30000)->where('summary.customer.available_credit_centavos', 10000)
        ->where('summary.supplier.outstanding_centavos', 30000)->where('summary.supplier.overdue_centavos', 0)
        ->where('summary.supplier.advance_centavos', 0));
});

it('counts gross posted cash once and excludes drafts voids future days and other contacts', function (): void {
    Payment::factory()->posted()->create(['contact_id' => $this->contact->id, 'payment_date' => '2026-11-29', 'amount_centavos' => 80000, 'allocated_centavos' => 30000, 'fee_centavos' => 400]);
    Payment::factory()->posted()->disbursement()->create(['contact_id' => $this->contact->id, 'payment_date' => '2025-12-01', 'amount_centavos' => 5000]);
    Payment::factory()->posted()->create(['contact_id' => $this->contact->id, 'payment_date' => '2026-11-30']);
    Payment::factory()->posted()->create(['contact_id' => $this->contact->id, 'payment_date' => '2025-11-30']);
    Payment::factory()->create(['contact_id' => $this->contact->id]);
    Payment::factory()->voided()->create(['contact_id' => $this->contact->id]);
    Payment::factory()->posted()->create();
    $this->get(route('admin.contacts.show', $this->contact))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('cashflow.11.receipts_centavos', 80000)->where('cashflow.11.payments_centavos', 0)
        ->where('cashflow.0.payments_centavos', 5000)->where('cashflow.1.receipts_centavos', 0));
});

it('filters pending email separately from payment status and gates sending for auditors', function (): void {
    $pending = Invoice::factory()->approved(100000, 0)->create(['contact_id' => $this->contact->id, 'number' => 'INV-PENDING', 'status' => Invoice::STATUS_PARTIALLY_PAID, 'amount_paid_centavos' => 30000]);
    Invoice::factory()->approved()->create(['contact_id' => $this->contact->id, 'sent_at' => now(), 'sent_to' => 'payer@example.test']);
    Invoice::factory()->create(['contact_id' => $this->contact->id]);
    Invoice::factory()->voided()->create(['contact_id' => $this->contact->id]);
    Invoice::factory()->purchase()->approved()->create(['contact_id' => $this->contact->id]);
    $this->get(route('admin.contacts.show', [$this->contact, 'email' => 'pending']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.pending_send_count', 1)->has('activity.data', 1)->where('activity.data.0.id', $pending->id)
        ->where('activity.data.0.can_send', true)->where('activity.data.0.sent_at', null));
    $this->actor->syncRoles(['auditor']);
    $this->get(route('admin.contacts.show', [$this->contact, 'email' => 'pending']))->assertInertia(fn (Assert $page) => $page->where('activity.data.0.can_send', false));
});

it('paginates and sorts activity while keeping filters and summary independent', function (): void {
    Invoice::factory()->count(24)->approved(10000, 0)->create(['contact_id' => $this->contact->id]);
    $match = Invoice::factory()->approved(25000, 0)->create(['contact_id' => $this->contact->id, 'number' => 'INV-MATCH']);
    $this->get(route('admin.contacts.show', [$this->contact, 'sort' => 'amount', 'direction' => 'desc']))->assertInertia(fn (Assert $page) => $page
        ->has('activity.data', 20)->where('activity.total', 25)->where('activity.data.0.id', $match->id));
    $this->get(route('admin.contacts.show', [$this->contact, 'search' => 'INV-MATCH']))->assertInertia(fn (Assert $page) => $page
        ->has('activity.data', 1)->where('summary.customer.outstanding_centavos', 265000));
    $this->get(route('admin.contacts.show', [$this->contact, 'sort' => 'total; DROP TABLE']))->assertSessionHasErrors('sort');
});

it('retains historical categories on inactive contacts whose roles changed', function (): void {
    Invoice::factory()->approved()->create(['contact_id' => $this->contact->id]);
    $this->contact->update(['is_customer' => false, 'is_active' => false]);
    $this->get(route('admin.contacts.show', [$this->contact, 'category' => 'invoices']))->assertInertia(fn (Assert $page) => $page
        ->where('summary.customer.has_history', true)->has('activity.data', 1)->where('can.create_invoice', false)
        ->where('can.make_payment', false)->where('can.customer_statement', false)->where('can.supplier_statement', true));
});

it('loads only the selected details and excludes foreign student links', function (): void {
    ContactStudent::create(['contact_id' => $this->contact->id, 'lms_student_id' => 50, 'student_name' => 'Student One', 'is_primary_payer' => true]);
    $other = School::factory()->create();
    ContactStudent::create(['school_id' => $other->id, 'contact_id' => $this->contact->id, 'lms_student_id' => 60, 'student_name' => 'Foreign Student', 'is_primary_payer' => false]);
    $this->get(route('admin.contacts.show', [$this->contact, 'tab' => 'details']))->assertInertia(fn (Assert $page) => $page
        ->has('students', 1)->where('students.0.student_name', 'Student One')->where('activity', null)->has('cashflow', 0)->where('documents', null));
});

it('warns and excludes malformed mixed currencies from aggregates without relabelling rows', function (): void {
    $invoice = Invoice::factory()->approved(10000, 0)->create(['contact_id' => $this->contact->id]);
    DB::table('pas_invoices')->where('id', $invoice->id)->update(['currency' => 'AED']);
    $this->get(route('admin.contacts.show', $this->contact))->assertInertia(fn (Assert $page) => $page
        ->has('warnings', 1)->where('summary.customer.outstanding_centavos', 0)->where('activity.data.0.currency', 'AED'));
});

it('lists only existing owned archives without returning their sensitive payloads', function (): void {
    $invoice = Invoice::factory()->approved()->create(['contact_id' => $this->contact->id]);
    Invoice::factory()->approved()->create(['contact_id' => $this->contact->id]);
    DocumentArchive::create(['school_id' => $this->contact->school_id, 'document_type' => 'invoice', 'document_id' => $invoice->id, 'currency' => 'PHP', 'currency_display' => 'code', 'html' => '<p>private</p>', 'metadata' => [], 'pdf_base64' => base64_encode('private'), 'sha256' => hash('sha256', 'private'), 'reconstructed' => false]);
    $statement = ContactStatement::factory()->create(['contact_id' => $this->contact->id, 'number' => 'SOA-TEST']);
    ContactStatementArchive::create(['school_id' => $this->contact->school_id, 'contact_statement_id' => $statement->id, 'pdf_content' => base64_encode('pdf'), 'pdf_sha256' => hash('sha256', 'pdf'), 'xlsx_content' => base64_encode('xlsx'), 'xlsx_sha256' => hash('sha256', 'xlsx'), 'metadata' => []]);
    $count = DocumentArchive::count();
    $this->get(route('admin.contacts.show', [$this->contact, 'tab' => 'documents']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('documents.data', 2)->where('documents.data.0.kind', 'statement')->where('documents.data.0.xlsx_url', route('admin.reports.contact-statements.download', [$statement, 'xlsx'], false))
        ->missing('documents.data.0.snapshot')->missing('documents.data.0.html')->where('activity', null));
    expect(DocumentArchive::count())->toBe($count);
});

it('preserves local contact navigation and rejects arbitrary return destinations', function (): void {
    $this->get(route('admin.contacts.show', [$this->contact, 'return_to' => '/admin/contacts?search=Acme&role=customer&page=2']))->assertInertia(fn (Assert $page) => $page
        ->where('back_url', '/admin/contacts?search=Acme&role=customer&page=2'));
    $this->get(route('admin.contacts.show', [$this->contact, 'return_to' => 'https://evil.test/admin/contacts']))->assertInertia(fn (Assert $page) => $page->where('back_url', '/admin/contacts'));
    $payload = $this->contact->only(['code', 'name', 'is_customer', 'is_supplier', 'is_active']);
    $this->from(route('admin.contacts.show', [$this->contact, 'tab' => 'details']))->put(route('admin.contacts.update', $this->contact), $payload)->assertSessionHasNoErrors()->assertRedirect('/admin/contacts/'.$this->contact->id.'?tab=details');
    $this->from('https://evil.test/admin/contacts/'.$this->contact->id)->put(route('admin.contacts.update', $this->contact), $payload)->assertRedirect('/admin/contacts');
});

it('shows payment and credit activity without applying reversed allocations', function (): void {
    $payment = Payment::factory()->posted()->create(['contact_id' => $this->contact->id, 'reference' => 'RECEIPT-SEARCH', 'amount_centavos' => 60000, 'allocated_centavos' => 40000]);
    $invoice = Invoice::factory()->approved()->create(['contact_id' => $this->contact->id]);
    $credit = CreditNote::factory()->forInvoice($invoice)->approved()->create(['total_centavos' => 30000]);
    CreditNoteAllocation::factory()->create(['credit_note_id' => $credit->id, 'invoice_id' => $invoice->id, 'amount_centavos' => 10000]);
    CreditNoteAllocation::factory()->create(['credit_note_id' => $credit->id, 'invoice_id' => $invoice->id, 'amount_centavos' => 5000, 'reversal_date' => '2026-11-29']);
    $this->get(route('admin.contacts.show', [$this->contact, 'category' => 'payments', 'search' => 'RECEIPT-SEARCH', 'status' => 'posted']))->assertInertia(fn (Assert $page) => $page
        ->has('activity.data', 1)->where('activity.data.0.id', $payment->id)->where('activity.data.0.kind', 'payment')
        ->where('activity.data.0.total_centavos', 60000)->where('activity.data.0.paid_centavos', 40000)->where('activity.data.0.can_send', false));
    $this->get(route('admin.contacts.show', [$this->contact, 'category' => 'credits', 'status' => 'approved']))->assertInertia(fn (Assert $page) => $page
        ->has('activity.data', 1)->where('activity.data.0.kind', 'credit')->where('activity.data.0.credited_centavos', 10000)->where('activity.data.0.due_centavos', 20000));
});

it('keeps effective system accounts visible while excluding inactive options and foreign overrides', function (): void {
    $system = ChartOfAccount::query()->where('system_code', ChartOfAccount::SYSTEM_AR_CONTROL)->first();
    if ($system === null) {
        $system = ChartOfAccount::factory()->asset()->create(['system_code' => ChartOfAccount::SYSTEM_AR_CONTROL]);
    }
    $system->update(['is_active' => false]);
    $other = School::factory()->create();
    $foreign = ChartOfAccount::factory()->asset()->create(['school_id' => $other->id]);
    $this->contact->update(['receivable_account_id' => $foreign->id]);
    $this->get(route('admin.contacts.show', [$this->contact, 'tab' => 'financial']))->assertInertia(fn (Assert $page) => $page
        ->where('accounts.receivable.id', $system->id)->where('contact.receivable_account', null)
        ->where('receivableAccountOptions', fn ($options) => collect($options)->doesntContain(fn ($option) => in_array($option['id'], [$system->id, $foreign->id], true))));
});

it('resolves credit and acknowledgement archives through owned source records', function (): void {
    $invoice = Invoice::factory()->approved()->create(['contact_id' => $this->contact->id]);
    $credit = CreditNote::factory()->forInvoice($invoice)->approved()->create();
    $payment = Payment::factory()->posted()->create(['contact_id' => $this->contact->id]);
    $ack = PaymentAcknowledgement::factory()->create(['payment_id' => $payment->id]);
    $other = School::factory()->create();
    foreach ([['credit_note', $credit->id], ['payment_ack', $ack->id]] as [$type, $id]) {
        DocumentArchive::create(['school_id' => $this->contact->school_id, 'document_type' => $type, 'document_id' => $id, 'currency' => 'PHP', 'currency_display' => 'code', 'html' => '<p>private</p>', 'metadata' => [], 'pdf_base64' => base64_encode('private'), 'sha256' => hash('sha256', 'private'), 'reconstructed' => false]);
        DocumentArchive::create(['school_id' => $other->id, 'document_type' => $type, 'document_id' => $id, 'currency' => 'PHP', 'currency_display' => 'code', 'html' => '<p>foreign</p>', 'metadata' => [], 'pdf_base64' => base64_encode('foreign'), 'sha256' => hash('sha256', 'foreign'), 'reconstructed' => false]);
    }
    $this->get(route('admin.contacts.show', [$this->contact, 'tab' => 'documents']))->assertInertia(fn (Assert $page) => $page
        ->has('documents.data', 2)->where('documents.data.0.kind', 'credit_note')
        ->where('documents.data.1.pdf_url', route('admin.payments.acknowledgement.pdf', $payment, false)));
});

it('labels an archived supplier bill correctly without changing its download route', function (): void {
    $bill = Invoice::factory()->purchase()->approved()->create(['contact_id' => $this->contact->id]);
    DocumentArchive::create(['school_id' => $this->contact->school_id, 'document_type' => 'invoice', 'document_id' => $bill->id, 'currency' => 'PHP', 'currency_display' => 'code', 'html' => '<p>bill</p>', 'metadata' => [], 'pdf_base64' => base64_encode('bill'), 'sha256' => hash('sha256', 'bill'), 'reconstructed' => false]);
    $this->get(route('admin.contacts.show', [$this->contact, 'tab' => 'documents']))->assertInertia(fn (Assert $page) => $page
        ->where('documents.data.0.kind', 'bill')->where('documents.data.0.pdf_url', route('admin.invoices.print', $bill, false)));
});
