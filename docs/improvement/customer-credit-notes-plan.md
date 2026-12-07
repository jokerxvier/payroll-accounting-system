# Customer Credit Notes — Implementation Plan

Date: 25 November 2026  
Delivery owner: Phase 10, Slice 10b / W7  
Status: Recommendations accepted; implemented, activated and validated locally on 26 November 2026. Organisation-specific Finance rollout acceptance remains pending.

## User experience

Add an **Add Credit Note** action to an eligible sales invoice. The user enters a credit amount and reason, reviews the result, and saves a draft. An authorised approver selects **Approve & Issue**. The system supplies the customer, original invoice reference, organisation currency, credit reference and calculated tax breakdown.

For invoices containing several charges, default to a proportional reduction of the remaining original charges, with an expandable line breakdown and an option to select particular charges. The accepted implementation uses deterministic integer rounding; Finance reviews organisation-specific examples during rollout acceptance. Keep technical accounting fields out of the normal form.

After issue, show the credit on the original invoice, the updated amount due, any available customer credit, and **Download PDF**. Optional manual email is a separate action. An accounting credit-notes page provides search and history; the invoice remains the main entry point.

## Confirmed scope

- Customer credit notes belong in Phase 10. Supplier credits, cash refunds and official receipts remain outside this release.
- Preserve the original invoice, its number, issued PDF and financial history.
- Preserve organisation isolation and one fixed currency per organisation. No exchange-rate conversion.
- Internal references are allocated when drafts are created; existing document numbers remain unchanged.
- Reuse existing roles: super-admin, accountant and payroll-officer prepare drafts; super-admin and accountant approve/void. Auditors can view/print. Platform administrators retain their existing override, subject to tenant and state checks. Existing roles do not require the maker and approver to be different people.

## Existing features versus new work

| Existing foundation | Work required for credits |
| --- | --- |
| Sales invoices, lines, customers and saved net/tax amounts | Credit headers/lines linked to an original invoice; cumulative credit limits |
| Drafts, approval policies, audit history | Credit-specific actions, permissions and screens |
| Balanced journal posting, reversal and accounting-period guards | Credit posting and reversal coordinated with document state |
| Payment allocations and invoice balances | Separate credit allocations; preserve actual cash-paid amounts |
| Receivables dashboard and online payment links | Credit-aware balances, ageing, checkout and settlement limits |
| Immutable issued-document archives | Credit PDF, archive support and optional manual email |
| Fixed invoice/bill reference allocator | Slice 10a configurable series, extended with a credit-note series |

Credit notes are new functionality. Some existing comments still describe the removed official-numbering scheme; current code allocates internal references at draft creation.

## Accepted decisions

The user accepted these recommended defaults on 26 November 2026. Finance review of organisation-specific examples and document appearance remains a rollout acceptance step.

| Decision | Recommended starting point | Affects |
| --- | --- | --- |
| Original document | One issued sales invoice per credit note; include partially/fully paid invoices. No standalone credits. | Draft eligibility |
| Paid invoices and unused credit | Apply up to the original invoice's unpaid balance; retain the remainder for future invoices of the same customer, organisation and currency. Never alter previous cash payments. | Allocation and balances |
| Later use of customer credit | Staff explicitly choose a future invoice. Credit belongs to the payer and can cover another child's invoice for that same payer, with the same original receivable account. | Allocation screen |
| Tax and limits | Use original issued net/tax amounts and posting accounts, not today's tax settings. Allow partial/full reductions with deterministic rounding and cumulative original-line caps. Finance confirms PHP/AED examples and account mappings. | Calculation and posting |
| Opening balances | Require a separate Finance-approved mapping for imported opening items that lack original lines/tax/posting detail; do not infer that history. | Legacy invoice eligibility |
| Documents | Archive a PDF at issue, with optional manual email; no automatic sending. Finance confirms the credit-note layout for each organisation. | Issue and delivery |
| Cancellation | Require a reason and an eligible business date; reverse active credit allocations and the credit's posting together. Retain originals and show cancelled copies clearly. | Reversal and statements |
| Number format | Start with configurable `CN-2026-00001`, per organisation and issue year, using Slice 10a's shared allocator. | Numbering |

## Implementation sequence

These slices deliver one complete feature. Enable issue/allocation controls only after the balance, document and reversal protections are integrated and tested.

### 1. Confirm examples and reference numbering

Resolve the decisions above and agree unpaid, partially paid, fully paid, tax and cancellation examples. Complete/reuse Slice 10a's atomic organisation/type reference service before enabling numbered credit drafts. Preserve existing invoice/bill references.

**Exit:** agreed examples and collision-safe credit references, including concurrent first allocation and backdated issue years.

### 2. Add credit records and the draft form

Add tenant-scoped `CreditNote`, `CreditNoteLine` and dated credit-allocation/reversal records through additive migrations. Store source invoice/line links, currency, positive integer monetary amounts, reason, business dates, actor timestamps, original calculation/account snapshots, journal links and a draft revision. Use `draft`, `approved` and `voided` document states; derive available/partially applied/fully applied credit separately.

Follow the repository's request → controller → action/service → repository/model structure. Add the **Add Credit Note** action, draft create/edit/show pages and read-only audit history. Validate customer/source/currency on the server and reject stale draft edits.

**Exit:** a draft can be reviewed without changing invoice balances or the ledger.

### 3. Implement approval and history protection

Under consistent locks, reload the source invoice and all effective prior credits; recheck eligibility and remaining creditable net/tax amounts. Reject a source whose posting has already been reversed. Approval posts once through `PostJournalEntry`, applies the agreed original-invoice credit, updates balances and archives the issued PDF atomically. Posting/archive failure must leave the draft unissued. Add credit-type archive support and the core PDF template here; complete presentation and delivery in Slice 5.

Credit calculations must not reuse `InvoiceTotalsCalculator` unchanged: it reads the current tax-rate relation. Resolve historical tax/account treatment from issued amounts and source posting evidence. Missing evidence requires explicit handling.

**Exit:** repeated requests cannot duplicate posting or exceed original values; approved figures and archived documents cannot be edited/deleted.

### 4. Integrate payments, allocations and reversals

Extend the central balance calculation with a separate credited amount:

`amount due = original invoice total − posted cash allocations − effective credit allocations`

Show cash received, credit applied and available customer credit separately. Applying already-issued credit settles an invoice without recording another cash receipt or duplicating the original credit posting. Unused credit remains on the original receivable control account. Reject allocation if the credit and target invoice use different original receivable control accounts; matching customer/currency alone is insufficient.

Harden existing payment posting: a payment drafted before a credit must recheck each invoice's current balance when posted. Coordinate credit approval, allocation, payment posting, gateway callbacks and voids using the same lock order and idempotency rules. Database locks must be held within transactions, following [Laravel's locking guidance](https://laravel.com/framework/docs/13.x/queries#pessimistic-locking).

Store allocation and reversal business dates without deleting issued history. Block source-invoice cancellation while effective credit notes remain. Also block cancellation of any target invoice with active credit allocations until those allocations are reversed. Prevent direct journal reversal of credit, invoice or payment postings from bypassing their document and balance updates. Credit cancellation must restore every affected balance in the same transaction and respect closed accounting periods.

Recommended date rules: a credit cannot predate its source invoice; an allocation cannot predate either document; cancellation cannot predate the activity it reverses. A source invoice may be in a closed historical period, while the new credit/reversal posts to an eligible open period without changing the original posting date.

For backdated activity, enforce cumulative credit/allocation limits throughout every affected business-date interval, not just against today's available balance. For example, cancelling an older credit today must not permit a replacement backdated into the interval when both would have been active. Reject backdating when valid historical limits cannot be established.

**Exit:** partial/paid invoices, later use, cancellations and concurrent payments reconcile without double application.

### 5. Update documents, reports and payment screens

Complete the credit PDF with its own reference, source invoice, reason, currency and net/tax/total breakdown. Preserve original invoice bytes. Use a dedicated template without invoice payment links or assumed country-specific labels. If selected, queue manual email after commit with delivery history and safe retries.

Update invoice detail/list/status labels, payment pickers, customer summaries, receivables ageing/dashboard, related exports, public checkout and gateway settlement caps. Present credits as reductions, keeping collection totals cash-only. Supply business-dated credit/allocation/reversal activity to Phase 10d statements; the full statement-export feature stays in that slice.

**Exit:** all affected views agree; historical statements can distinguish issue, use and cancellation dates.

### 6. Validate and demonstrate

Use Pest for actions, policies, balances, posting, migrations and tenant/currency boundaries; Vitest for the form and state-dependent controls. Add isolated MySQL concurrency tests for simultaneous credit/payment approval, duplicate issue, first reference allocation and cancellation races. Test queued delivery with fakes and an approved local mailbox.

| Example | Expected result under the recommended policy |
| --- | --- |
| Unpaid invoice 1,000; credit 200 | Due 800; cash received remains 0 |
| Invoice 1,000; cash paid 800; credit 300 | Due 0; available customer credit 100; cash remains 800 |
| Fully paid invoice 1,000; credit 200 | Available customer credit 200; no cash refund |
| Multiple credits | Combined original-line net/tax credit cannot exceed the original amounts |
| Changed tax settings or branding | Credit uses original tax evidence; previously issued PDFs stay unchanged |
| Used credit cancelled later | Dated reversals restore affected balances; earlier history remains available |
| Wrong school/customer/currency or closed posting date | Reject with no partial changes |
| Draft payment followed by a credit | Posting revalidates the reduced balance; no over-settlement |
| Replacement credit backdated before an earlier cancellation | Historical cumulative limits still hold throughout the overlapping dates |

Run relevant regression suites and frontend/backend checks. Compare pre-existing records before/after additive local migration. Demonstrate with separate fictional accounting data in AED Demo School and a PHP test organisation; do not modify payroll or real customer records to manufacture examples.

**Release gate:** Finance accepts the agreed examples, credit layout, reconciled balances and cancellation behavior. Implementation follows the recommendations accepted by the user; organisation-specific rollout acceptance remains separate.

## Implementation and validation — 26 November 2026

- Delivered invoice-led draft/review/approval, original-charge calculations, separate credit allocation and reversal, cancellation history, archived PDF and tracked optional email. Added organisation/type numbering settings without renumbering existing documents.
- Preserved original posting accounts, tenant/currency boundaries, revision checks, closed-period guards and original invoice/PDF content. Payment posting and direct reversals cannot bypass credit limits. Backdated changes cannot precede related financial activity. Business dates follow existing accounting-period rules rather than a server-UTC “today” cutoff; new form defaults cannot precede their source document.
- Applied three additive local migrations for numbering/balances, credit records and email delivery. Compared all 662 original rows across 18 tables before/after migration and demonstration: unchanged. No LMS writes or payroll changes. Local Horizon is running with no failed jobs.
- Backend: 2,470 passed, 10 skipped in the full Unit/Feature/Architecture run (11,241 assertions); the final business-date endpoint regression passed 8 tests/68 assertions. PHPStan, Pint and diff checks passed.
- Frontend: final full suite passed 570 tests across 61 files, including the date-default regressions. TypeScript, ESLint, formatting and production build passed.
- Isolated MySQL: all 78 migrations succeeded in a newly owned temporary schema. Six overlapping two-process races passed: first reference allocation, competing credit caps, payment/credit ordering in both directions and close/approval ordering in both directions. Nested transactions with an older read snapshot are covered. Every application query checked the owned schema; LMS queries were rejected; cleanup verified the temporary schema no longer existed.
- Browser: completed Add Credit Note → save draft → Approve & Issue in AED Demo School. Invoice `INV-2026-00001` (id 27) totals AED 1,000; `CN-2026-00001` (id 1) credits AED 200; amount due is AED 800 and actual cash remains zero. Draft saving changed no balance; issue created a balanced journal and retained the original invoice/PDF. PDF download, visual PDF inspection, mobile layout at 390px, default date and related-invoice link passed. Another tenant receives 404 for both the credit and PDF. No email was sent.

Limits retained: credits require original posting evidence; imported opening items without that evidence are rejected. Later allocation requires the same customer, organisation, currency and original receivable account. Supplier credits, refunds, official receipts, payment acknowledgements and full statement exports are not delivered by this slice.

## Repository references

- [Invoice balance calculation](../../app/Services/Accounting/InvoiceBalanceService.php), [receivables queries](../../app/Services/Accounting/Reports/ReceivablesService.php)
- [Invoice approval](../../app/Actions/Accounting/ApproveInvoice.php), [payment posting](../../app/Actions/Accounting/PostPayment.php)
- [Accounting roles](../../app/Policies/Pas/AccountingRoles.php), [document archives](../../app/Services/Documents/DocumentArchiveStore.php)
- [Confirmed client scope](payroll-accounting-client-requests.md#w7-add-customer-credit-notes), [Phase 10 delivery tracking](../../rules/PLAN.md#phase-10--accounting-documents-and-statements)
