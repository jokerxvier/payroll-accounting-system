# Contact Details and Statement Layout Plan

Date: 29 November 2026

Status: Implemented following approval of the UI concept on 29 November 2026. The contact overview, statement redesign, and individual pending-invoice email workflow are complete. Final verification is recorded below.

Clicking a name in Contacts should open a useful customer or supplier overview, following the information hierarchy in the supplied Xero screenshot and the application's existing visual theme. From that overview, staff can open a statement for a specific period. The statement should make the selected contact, reporting dates, balances, and save/download actions easy to find.

The contact overview answers **“What is happening with this contact?”** The statement answers **“What was this account's position over these dates?”** They share navigation and document links, while retaining their different purposes.

## Implementation and verification

- Added the contact details route and four tabs, balance summaries, twelve-month cash activity, searchable transaction lists, issued document links, safe return navigation, and validated contact preselection for new invoices and payments.
- Applied the approved statement hierarchy to preview and saved pages, including compact date controls, prominent balances, report tabs, and fixed-copy download actions.
- Shared the recipient-review dialog between invoice and contact pages. Initial sends are protected against duplicate requests under the invoice lock; explicit resends remain available. Queue errors stay visible and do not undo financial posting. Send timestamps are labelled as requests or historical records, never proof of delivery.
- Added missing-logo guidance for authorised staff. No school logo was supplied or uploaded. Existing archives retain their original branding; external email images still require a publicly reachable application URL.
- Focused backend checks passed: 54 contact overview/controller tests (587 assertions), and 57 transaction-preselection/email tests (198 assertions). Focused frontend checks passed: 28 contact/dialog tests and 22 statement tests, plus invoice/form regressions. The full frontend run passed 640 tests before the final statement layout assertion, which also passed in its focused run.
- Frontend lint, formatting, TypeScript, PHP static analysis, PHP formatting, and production build passed. The full backend run passed 2,691 tests with 11 skipped; its 12 browser tests initially could not start because the installed Playwright browser runtime was missing. Installing the matching runtime fixed that environment issue. All 14 browser tests then passed (including two new contact/statement tests, 86 assertions).
- Automated browser checks cover contact-list navigation, recipient review without sending, supplier statement navigation and return, and both pages fitting a 360-pixel viewport. Interactive review of the user's Chrome session remains blocked by its open extension panel. No real email delivery is claimed.

## Existing behaviour

The following sections preserve the original design brief and describe the starting point and agreed scope.

| Area | Current implementation | Planned change |
| --- | --- | --- |
| Contacts list | Names are plain text; editing opens a side panel. The resource route explicitly excludes `show`. | Link names to `/admin/contacts/{contact}` and retain the existing Edit action. |
| Statements | Customer/supplier shortcuts already open the statement report with the contact selected. | Keep these shortcuts and add prominent statement actions to the overview. |
| Contact edits | Successful updates always redirect to the Contacts list. | Return to the originating contact page or filtered list after editing. |
| New invoice | The create page accepts the document type but does not preselect a contact. | Add validated contact preselection for invoices and bills. |
| New payment | The server reads `contact_id` to load outstanding documents, but the new payment form still starts with no contact selected. | Carry the selected contact through the page props and form defaults. |
| Financial records | Invoices, bills, receipts, disbursements, customer credits, opening items, and statements already exist. | Present existing records without adding another accounting workflow. |
| Saved documents | Issued PDFs use document archives; statements have separate frozen PDF/Excel archives. | Link to existing authorised view/download routes. |
| Invoice email | Issued sales invoices already have a recipient dialog and send/resend action on their own page. | Expose pending emails and individual Send invoice actions from the contact overview. |

The supplied statement URL selects **Supplier** and contact **10**. It is the statement preparation and preview screen; saved statement copies have their own numbered detail page.

## Navigation

1. **Contacts → contact name → contact overview.** Use a real keyboard-accessible link; Edit and statement shortcuts remain separate controls.
2. **Contact overview → View statement → statement preview.** Preselect the contact and customer/supplier side. Contacts with both roles get clearly labelled choices.
3. **Preview → Save statement → saved statement → Download PDF or Excel.** Saving remains an explicit action that creates a fixed copy.
4. Provide a clear route back to the contact and preserve the Contacts list's search, role filter, and page when returning.

Use named routes and generated Wayfinder links. Any return destination must be validated against permitted local routes; never accept arbitrary redirect URLs.

## Contact overview

### Header and actions

Show the contact name, initials, contact code, Customer/Supplier badges, active status, and available email/phone/address details. Put **Edit**, **View statement**, and a **New** menu in the header. Use the current warm neutral theme, semantic colours, and existing components.

The New menu offers **Sales invoice** and **Receive payment** for customers, and **Supplier bill** and **Make payment** for suppliers. Only show actions supported by the contact's current role, active state, and the user's permissions. Existing approval and posting steps still apply. Credit notes continue to start from an eligible original invoice.

Inactive contacts remain readable, with their history and statements accessible. Historical customer or supplier activity must remain discoverable even if that role is later removed; a role badge is not a reason to hide financial history. Existing statement role validation remains in force and should be explained if it prevents preparing a new statement.

### Tabs

| Tab | Content |
| --- | --- |
| **Activity** — default | Current outstanding and overdue amounts, separate available credits/advances, a twelve-month receipts or payments chart, and searchable transaction lists. |
| **Contact details** | Name, code, email, phone, address, tax identifier, notes, and linked students with their payer relationship. Reuse existing student-link snapshots. |
| **Financial details** | Organisation currency, receivable/payable account overrides and effective defaults, plus links to the relevant statements. |
| **Documents** | Existing issued invoice/credit PDFs, issued payment acknowledgements, and saved statements with PDF/Excel downloads where supported. |

Customer and supplier figures stay separate when the same contact has both roles. Activity lists can switch between invoices, bills, payments, and customer credits; show only relevant categories, including categories containing historical records.

The Activity layout places a compact balance summary beside the chart on desktop, with the transaction table below. On mobile, stack the summary and chart, wrap actions, and contain horizontal scrolling inside the table. The graph has an accessible Table alternative showing the same monthly totals.

### Activity table

Use the project's `DataTable` with server-side pagination, deterministic sorting, and URL-backed filters. Start with document/reference search, status, and transaction category. Dates use the shared DatePicker if a date filter is added.

Invoice/bill columns: reference, issue date, due date, total, cash paid, credit applied where applicable, remaining due, and status. References open the existing document page. Payment rows show payment date, reference, direction, amount, and status. Credit rows distinguish total, applied, and available credit.

Do not label a credit-settled invoice as cash paid or invent a paid date. A future paid-date field needs a defined settlement rule. Summary cards and the twelve-month chart describe the whole contact and do not silently change when the table is searched.

### Financial definitions

| Figure | Definition |
| --- | --- |
| Outstanding invoices or bills | Sum remaining balances on issued, non-void documents, using the existing total less cash paid less effective credits calculation. Include contact-owned opening items; exclude drafts. |
| Overdue | The outstanding subset with a due date before today in the application's reporting timezone. Documents due today are not overdue. |
| Available customer credit | Unapplied amounts on approved, non-void customer credits after effective allocations and reversals. Display separately from invoice amounts due. |
| Advances | Unallocated posted payments, separated into customer receipts and supplier disbursements. Never subtract them silently from individual documents. |
| Customer receipts chart | Gross customer payments currently posted, grouped by payment business date, counted once per payment, including unallocated receipts. Gateway fees do not reduce the customer-facing amount. |
| Supplier payments chart | Posted disbursements to the supplier, grouped by payment business date. Keep this separate from customer receipts. |

The chart covers the current month to today plus the preceding eleven calendar months, with zero-filled months. Draft, voided, and future-dated payments are excluded. Label it **Customer receipts** or **Supplier payments** so it is not mistaken for net bank deposits. Subsequent voids can change this current-state chart; it is not a frozen historical statement.

Label overview totals **Current recorded balances**. Historical positions at a chosen cutoff belong to Statements. Keep money as integer minor units, honour record/organisation currency, and use the existing Money formatting components. Do not aggregate mismatched currencies or assign unattributed ledger balances to a contact.

### Send pending invoice emails

Add an **Invoices to email** count and **Pending send** filter on the customer's Activity tab. Each eligible row has **Send invoice**. “Pending send” means an issued sales invoice with no recorded send request; it is independent of whether the invoice is unpaid, overdue, or partially paid. Drafts show **Awaiting approval**, and supplier bills and voided invoices have no send action.

Clicking Send invoice opens a focused dialog showing the invoice reference and amount, with the customer's email prefilled and editable. If there is no email on file, show **Email required** and allow an address for this send. A one-off address must not silently overwrite the contact. Staff review the recipient and select **Send invoice**; opening the page or dialog never sends anything.

Reuse the existing invoice email, archived PDF attachment, payment link, permission checks, and `SendInvoiceEmail` action. Sending must retain the existing invoice balance, approval, and payment status. Do not email a supplier statement or introduce statement emailing through this action.

During submission show **Sending…** and disable repeated clicks. Refresh the row and pending count afterward without losing table filters. Display validation and submission failures in context. Previously requested emails have a separate **Resend invoice** action with recipient review; an intentional resend is distinct from retrying the same pending-send request.

**Delivery status limitation:** the current `sent_at` field is set before mail queue handoff, and explicit recipient submission currently permits resends. It is not proof of delivery. Use **Send requested** and the recorded address/time when that is the available evidence; do not invent Delivered, Opened, or persistent Queued/Failed states. Imported opening items with a historical `sent_at` but no `sent_to` should show **Historical send record**, not a claimed email delivery from this system. If queue handoff fails after the claim, surface the error and offer an explicit retry/resend; do not report success from the timestamp alone.

Extend the initial-send path to recheck eligibility and the unsent state under the existing lock even when a recipient is supplied, so stale tabs cannot silently turn an initial send into a resend. Preserve the separate deliberate resend behaviour. Durable delivery tracking and bulk emailing remain later enhancements.

## Statement layout improvements

The current screen stacks a preparation form, preview, opening and closing cards, several report tables, the Save action, and saved history. The redesign should make the account and result visible first and keep less frequently used detail within easy reach.

### Proposed screen order

1. **Contact heading.** Show the contact name, Customer statement or Supplier statement, reporting dates, currency, and Back to contact. On the general Statements screen, show a neutral heading until a contact is selected.
2. **Compact controls.** Group the contact selector, statement side, From/To dates, and Preview/Update preview action together. Add This month, Last month, and This year shortcuts. Use a searchable contact picker for larger registers. Preserve the selected contact when switching sides if it supports both roles.
3. **Preview status and action.** Show a clear Preview label with Save statement beside it, immediately above the report. Explain briefly that saving creates fixed PDF/Excel copies. If filters changed, display “Update the preview to use these dates” and disable saving the old result.
4. **Balance summary.** Make closing unpaid invoices/bills the main figure, with opening unpaid amounts alongside it. Show unused customer credit and advances separately. Keep net position secondary and explicitly informational; it must not be presented as the amount payable on an individual bill.
5. **Report sections.** Use accessible tabs for Activity, Invoice/Bill balances, and Credits and advances. Show counts and concise empty states. Keep the selected period visible; report rows remain ordered by the statement calculation so running balances stay meaningful.
6. **Saved copies.** Place previously saved statements in a clearly separate section showing reference, period, saved date, and PDF/Excel actions. For a selected contact, avoid repeating its name in every row. Retain pagination and contact/type filters.

On mobile, keep the contact, period, and main balance visible before the detailed tables. Stack form controls and wrap action buttons. Long contact names and document references must not widen the entire page. Use the same layout language on the saved statement page, with its reference, Saved badge, issue date, and downloads prominent at the top.

### Statement behaviour to preserve

- Keep existing business-date calculations, opening/activity/closing balances, separate customer/supplier sides, and credit/advance treatment.
- Keep blocking history errors visible above the balances and Save action. Label affected results incomplete; changing layout must not hide the reason saving is unavailable.
- Keep internal review notes accessible and visible when present. They must not be converted into customer-owned balances.
- Keep the stale-preview fingerprint, duplicate-save protection, processing state, permissions, and server validation.
- Changing dates or contact does not silently save, email, or download a statement. Saving creates a new numbered copy; it does not post accounting transactions.
- Existing saved statements continue to use their stored snapshot and archived PDF/Excel files. A refreshed preview never replaces an issued copy.
- Screen layout can improve while archived PDF/Excel bytes and financial figures remain unchanged. Document-template changes are a separate scope.
- Supplier reports can omit the always-inapplicable customer-credit column; customer reports retain credit information.

## School logo findings and follow-up

A read-only check of the organisation in the supplied link found that **PHP Demo School** (`php-demo`, school 4) has no `logo_path`. Its supplier statement `SOA-2026-00002` (statement 5) has no archived logo. The most recent invoice archive inspected (invoice 31) has neither a PDF logo nor an email logo URL. The templates already support school logos; these records had no configured school logo to capture.

PDFs embed the logo's image bytes when a document is issued. Invoice emails currently reference an absolute logo URL saved with the issued document. The configured application URL is `http://payroll-system.test`, so a future logo URL based on that setting would be local to the development environment and unsuitable for external recipients. The local public-storage link exists; its absence is not the cause found here.

Planned follow-up:

1. Make the selected organisation's branding state easy to identify, with a **School logo not set** notice and **Organisation settings** link for authorised staff. Each organisation needs its own intended logo; do not copy a different school's logo automatically.
2. Use the existing logo upload controls, then verify a newly created PDF and rendered invoice email use the correct school's image. Warn if a configured file is missing instead of silently implying the document is fully branded.
3. For deployment, use a publicly reachable HTTPS logo URL. Consider embedding a frozen logo image in email if external image loading must not depend on that URL; this requires a separate mail-rendering change and compatibility checks.
4. Preserve issued archives. Uploading a logo affects newly issued documents; it does not rewrite an old invoice, statement, or its resend. For statements, prepare and explicitly save a new copy after branding is corrected. Any request to replace an already-issued invoice's appearance needs a separately defined corrected-copy workflow.
5. Verify PHP/AED organisation isolation, absent/missing logos, logo replacement, queued email rendering, PDF inclusion, and original archive preservation. Actual test email delivery requires a specified test recipient.

The exact PDF or email originally noticed by the user has not been identified; the confirmed record findings above apply to PHP Demo School and the inspected archives.

## Implementation structure

### Backend

Add the contact `show` route while preserving the earlier static import/export routes. Use `ContactPolicy::view`, current-organisation checks, and a validated request for tab, category, search, status, sorting, and pagination.

Keep the controller thin. Add a `ContactOverviewService` and a repository contract/implementation for contact-scoped aggregates and paginated lists, with a binding in `RepositoryServiceProvider`. Return explicitly shaped props rather than raw models or archive contents.

Reuse existing accounting definitions and read current balances without calling the mutating `InvoiceBalanceService::recompute()` on a GET request. The statement builder currently locks its source records; do not run that full builder for every contact overview visit. Load only the selected tab's detailed data, and use aggregate queries instead of querying each row separately.

The Documents query must resolve contact ownership through each document's source: `DocumentArchive` has no direct `contact_id`. Statements use their separate archive model. Return metadata and authorised links only. Opening the tab must not issue an acknowledgement or generate a new archive.

Add validated invoice/payment preselection, including active status, correct customer/supplier role, current organisation, and permission checks. Preserve form edits during partial reloads. Update contact editing to return safely to the overview or list.

Include per-invoice send eligibility and recorded send metadata in contact activity props. Reuse/extract the invoice recipient dialog, enforce initial-send versus resend intent on the server, and retain the original invoice page's email workflow. Email submission errors must not roll back financial posting or change balances.

The first release should need no new financial tables or dependencies. Inspect actual query plans and existing indexes before proposing an additive index migration.

### Frontend

Primary files to add or update:

- `resources/js/pages/admin/accounting/contacts/index.tsx` and new `show.tsx`.
- `resources/js/types/contact.ts` and focused contact overview components under `resources/js/components/admin/`.
- Existing `contact-edit-sheet.tsx`, invoice/payment create pages, forms, and types for context-aware editing and preselection.
- Existing invoice `show.tsx` and a shared invoice email dialog for contact-row send actions.
- `resources/js/pages/admin/accounting/reports/contact-statements/index.tsx` and `show.tsx`.
- `resources/js/components/admin/contact-statement-body.tsx` and `resources/js/types/contact-statement.ts` as required by presentation changes.

Reuse PageHeader, DataTable, Tabs, Chart/Recharts, Money/RecordCurrency, DatePicker, status badges, empty states, and existing navigation patterns. Follow the installed Inertia 3 and Wayfinder conventions where older standards examples differ. Include loading, empty, error, keyboard-focus, and mobile states from the first slice.

## Delivery sequence

| Slice | Work | Completion criteria |
| --- | --- | --- |
| 1 — Statement clarity | Improve preview and saved-page hierarchy, controls, balances, report sections, and saved copies. | Staff can identify contact/period/balance, refresh a preview, save, and download without hunting through the page. Existing figures and protections are preserved. Back to Contacts works until the overview is available. |
| 2 — Contact overview foundation | Add route, authorisation, header, Contact details/Financial details tabs, clickable contact names, and edit return behaviour. | A customer, supplier, dual-role, or inactive contact opens correctly; editing returns to the expected page. |
| 3 — Financial activity | Add summary queries, twelve-month chart/table, transaction lists, filtering, and pagination. | Totals reconcile to existing source records and remain separated by role and currency. |
| 4 — Connected workflows | Add Documents, preselected invoice/payment actions, pending invoice email controls, and statement-to-contact navigation. | Every shortcut opens the correct authorised contact/document. Eligible pending invoices can be emailed individually after recipient review. Nothing is sent on page view. |
| 5 — Branding verification | Surface missing logo settings and verify the correct organisation's logo on newly issued PDFs and rendered emails; record deployment URL requirements. | Missing configuration is clear, new documents use configured branding, and existing archives retain their original appearance. |
| 6 — Verification | Run focused backend/frontend tests and desktop/mobile checks, followed by required quality gates. | The acceptance cases below pass and the existing workflows remain usable. |

## Acceptance and testing

- Contact names are keyboard-accessible links. List filters and pagination survive the round trip. Edit buttons still open the existing panel.
- A user cannot read another organisation's contact, totals, student links, document metadata, or downloads. Auditors can view permitted history but cannot create or edit.
- Test customer-only, supplier-only, dual-role, inactive, empty-history, and long-history contacts, including historical activity after a role change.
- For an invoice of 1,000 with 300 posted cash and 200 effective credit, show 500 due, 300 cash paid, and 200 credit applied. Do not include unused credit/advances as additional cash.
- Test drafts, voids, reversed credit allocations, opening items, missing due dates, due today versus yesterday, zero-activity months, month boundaries, future payment dates, multi-invoice receipts, and gateway fees.
- Invoice/payment shortcuts preselect the correct contact; forged, wrong-role, inactive, or cross-organisation identifiers cannot bypass existing validation.
- Pending invoice email tests cover an issued unsent invoice, a missing/invalid recipient, a one-off address, draft/void/supplier exclusions, auditor refusal, cross-organisation access, duplicate initial submissions, explicit resends, queue handoff failures, and stale invoice state. The UI must not claim delivery from `sent_at`, and emailing must preserve balances and partial-payment status.
- Statement redesign shows the same opening/activity/closing figures for the same inputs. Changing filters blocks saving until preview refresh; history errors and stale-source failures remain visible.
- Saved statements retain their original amounts and archive files after later transactions or contact edits. PDF/Excel actions remain authorised and never silently regenerate issued files.
- A configured school logo appears on new PDF/email renderings; a missing setting or file has clear guidance. Previously archived documents remain unchanged after logo upload/replacement. Do not send real email as part of automated verification.
- Check both customer and supplier layouts, PHP/AED formatting, light/dark themes, keyboard tabs and forms, narrow mobile widths, long references, and loading/empty/error states.

Extend the existing ContactController, ContactStatements, Invoice/Payment create, SendInvoiceEmail, SchoolLogo, document, and relevant frontend tests; add focused overview aggregate and page tests. Run affected tests, formatting, type checks, PHP analysis, production build/Wayfinder generation, and the repository's required checks before delivery. Run LMS/migration guardrails if those boundaries change.

## Deferred features

Average payment speed (“They pay in X days”), arbitrary document uploads, contact groups, new payment-term/default-discount fields, bulk sending, and contact merging are later enhancements. Payment speed needs an agreed treatment of partial payments, credit settlements, voids, and opening history. The first release delivers the overview, working shortcuts, existing documents, and a clearer statement workflow.

## Code references

- Contact routing and behaviour: `routes/admin.php`, `app/Http/Controllers/Admin/Accounting/ContactController.php`, `app/Policies/Pas/ContactPolicy.php`.
- Current contact data: `app/Models/Pas/Contact.php`, `app/Models/Pas/ContactStudent.php`, `resources/js/types/contact.ts`.
- Current balance rules: `app/Models/Pas/Invoice.php`, `app/Services/Accounting/InvoiceBalanceService.php`.
- Statement rules and saving: `app/Services/Accounting/Reports/ContactStatementService.php`, `ContactStatementCalculation.php`, `app/Actions/Accounting/SaveContactStatement.php`.
- Archived documents: `app/Services/Documents/DocumentArchiveStore.php`, `app/Models/Pas/ContactStatementArchive.php`.
- Email and branding: `app/Actions/Accounting/SendInvoiceEmail.php`, `app/Services/SchoolLogo.php`, `app/Services/Accounting/InvoicePdf.php`, `resources/views/mail/invoice-issued.blade.php`, `resources/views/contact-statements/pdf.blade.php`.
- Existing scope and status: `rules/PLAN.md`, particularly Phase 10 Slice 10d. This plan is an additional presentation/navigation enhancement and does not mark existing Finance acceptance or rollout gates complete.
