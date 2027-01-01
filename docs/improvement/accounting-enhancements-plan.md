# Accounting Enhancements Plan

**Source:** client PDF "Accounting System Enhancement Requirements" (8 pages, created 18 December 2026).
**Reviewed:** 28 December 2026, and again on 30 December 2026 with Phase 12 built. The copy received on 30 December is byte-for-byte the same file, so the requirements have not changed. The second review added what the sample screenshots show and the text does not.
**Status:** Phase 12 is built and awaits client acceptance. The rest is proposed. `rules/PLAN.md` stays authoritative; add these phases there once the scope is agreed.

## Summary

The PDF has 15 numbered sections. Items 1–11 mostly extend features or data the system already holds. Items 12–15 are new modules or change a foundation: reconciliation, bank accounts, user permissions, and staff who are not in the LMS.

Three points need the client before the affected work starts:

1. **"Branch / entity" does not exist in this system.** Six of the requests mention it (3, 6b, 8, 9, 14, 15). Today one organisation (school) is the only division of data.
2. **Bank feeds and reconciliation were explicit non-goals of Phase 5.** Approving those two requests reverses a recorded scope decision.
3. **The role table names quotations and purchase orders.** Neither module exists, and the PDF does not ask for them elsewhere.

## What the sample screenshots add

The PDF's samples come from the client's current accounting software. They show things the written requirements never ask for, so each needs a yes or no rather than a guess.

| Sample | Shows | Treatment |
|---|---|---|
| Bills to pay (item 6a) | A "Planned date" on each bill | Ask: E12 |
| Invoices to collect (item 6a) | "Expected date" with notes on each invoice | Ask: E12 |
| Invoices to collect | "Overdue by" in days, a sent marker, and a strip with the item count and total | Include in Phase 13 |
| Invoices to collect | 1,415 open invoices in one list | Design for it: page and filter on the server, and keep the selection across pages |
| Invoices to collect | Bulk Print, Email and Copy buttons | Leave out unless asked; the text requests bulk *recording* only |
| Invoices to collect | A "Deposit" button: many receipts banked as one amount | Ask: E13 |
| Bills to pay | Small daily expenses (taxi, phone load, meals) entered as bills | Supports E6 |
| Account transactions (item 10) | Spent, Received, Balance, transaction source and a status | Phase 14, except source and status, which are bank reconciliation and belong to Phase 16 |

## What exists today

This table records the position before Phase 12. Items 1, 2 and 4 are now built.

The PDF's own numbering is kept. It uses "6" twice, so those are 6a and 6b.

| PDF item | Today | Gap | Size |
|---|---|---|---|
| 1. Tax option | Server already calculates inclusive and exclusive (`InvoiceTotalsCalculator`, `is_vat_inclusive`). The form shows it as a "Prices include VAT" checkbox. | Dropdown, and a real "No tax" mode | S |
| 2. Invoice and receipt format | Branded PDF with logo, tax buckets, pay link and QR | Sample's layout, "Tax invoice" title, payment advice slip | M |
| 3. Bulk recording | One payment can settle several documents, but only after choosing one contact. Over-allocation is refused and the excess is held as an advance. | List of all open documents across contacts, multi-select, review step | L |
| 4. Payment receipt | "Payment acknowledgement": numbered, immutable, PDF and email, from posted receipts only | Rename, ledger reference, print and preview | S |
| 5. Register exports | Lists filter by type, status, text and date. No export. | Excel, CSV and PDF export; totals on screen | S |
| 6a. Screen references | Current screenshots only | Covered by 3, 4 and 5 | – |
| 6b. Credit note report | List page with search and status | Report with period and customer filters, totals, export | S |
| 7. Outstanding invoices | Invoice dashboard has ageing bands and the top 10 payers | Full summary, detail, drill-down, export | M |
| 8. Account summary | Trial balance already has opening, movement and closing figures, and links to the general ledger. Both export. | Account summary view; type and source document on ledger lines | S |
| 9. Sales tax summary | Tax report lists posted VAT account movements | Net amounts by treatment and rate, exempt and zero-rated, drill-down | M |
| 10. Account drill-down | General ledger page does this for one account. Dashboard tiles are not clickable. | Links from tiles, text search, a combined view for cash | S |
| 11. Global search | Each list has its own search | Search across modules, permission-aware | M |
| 12. Reconciliation | None | New | L |
| 13. Bank and collection accounts | Any chart account can be flagged as cash. No bank details, statement import or transfers. | New | L |
| 14. Users and permissions | Accounts come from the LMS at login. Roles are fixed in code; School Access grants two of them. | New permission model and user management | XL |
| 15. Manual staff | Every payroll profile requires an LMS staff record | Staff identity owned by payroll | L |

Sizes are relative to each other, not time estimates.

## Decisions needed

Each has a recommendation, so work can start as soon as it is confirmed.

| ID | Question | Recommendation | Blocks |
|---|---|---|---|
| E1 | What is a "branch" or "entity"? | Treat *entity* as the existing organisation. If they need branches within one, add an optional branch tag to documents and journal lines, and build it **before** bulk recording (13b), because retrofitting it touches every report. | 13b, 14–17 |
| E2 | Does "No tax" mean VAT-exempt or outside VAT? | Outside VAT: a separate line in the tax summary, never counted as VAT-exempt sales. | 12, 14 |
| E3 | Is "payment receipt" only a new name? | Yes. It remains an internal document, not a BIR official receipt, which D7 put out of scope. Existing `PA-` numbers stay. | 12 |
| E4 | One layout for all organisations? | One layout, with the title ("Tax invoice" or "Sales invoice") and tax label (TRN or TIN) set per organisation. Ask for a receipt sample too; the PDF only includes an invoice. | 12 |
| E5 | When items from several suppliers are selected, what is recorded? | One payment per supplier, posted together or not at all. One payment across suppliers would break the rule that a payment has one contact. | 13b |
| E6 | What are "recorded expenses"? | Supplier bills. The samples (taxi fare, phone load) can be entered as bills. A petty-cash or expense-claim module is separate scope. | 13b |
| E7 | Which tax rules and reporting categories apply, per country? | Finance supplies them. The PDF itself requires this before the tax summary is built. | Tax summary in 14 |
| E8 | Is an automatic bank feed required now? | No. Ship manual statement import first. A feed needs a chosen provider, bank coverage and a contract. | 16 |
| E9 | Who owns logins: the LMS or this system? | Both. LMS users keep signing in as now; administrators can also create payroll-only users. This changes the "LMS is the identity master" rule and needs password reset switched on. | 15 |
| E10 | Are quotations and purchase orders wanted? | Leave out. Give Sales and Purchases access to what exists. | 15 |
| E11 | If a manually added employee later appears in the LMS? | Provide a "link to LMS staff" action that keeps their payroll history. | 17 |
| E12 | Should bills carry a planned payment date, and invoices an expected date with notes? | Yes, as one optional date and note per document, used for sorting and filtering only. It never changes the due date or ageing. | 13c |
| E13 | When several customers' payments reach the bank as one deposit, should the system group them? | Yes, group them for display and for matching in Phase 16. Each customer still gets their own payment, receipt and ledger entry. | 13b |
| E14 | May someone who cannot post use bulk recording? | Yes, but only to save drafts. Posting stays with the roles that post today. | 13b |

### Client answers, 31 December 2026

| ID | Answer | Status |
|---|---|---|
| E1 | They have branches, in the UAE. Which ones, and whether they share one company and TRN, was not said. | **Open.** Branches of one company need the branch tag; separate companies can each be an organisation, which already works. |
| E2 | "No tax" is shown separately from VAT-exempt. | Confirmed |
| E3 | Asked whether the receipt is internal only, they asked for it to be optional. It already is: staff create one only when needed. | **Open:** internal or official |
| E4 | They have a preferred receipt format. | **Open:** sample not received |
| E5 | They want different suppliers, paid by bank or cash, recorded at once. They did not object to one payment per supplier. | Go ahead as recommended |
| E6 | Yes, provided they can add suppliers. Contacts already allows it. | Confirmed |
| E12 | Yes, but optional. | Confirmed |
| E13 | Yes, but "based on the invoice issued by the supplier", which does not answer a question about customer deposits. | **Open** |
| E14 | Staff who cannot post may prepare payments for approval. | Confirmed |

E7–E11 have not been put to the client yet.

### Client answers, 1 January 2027

These replace the open rows above.

| ID | Answer | Status |
|---|---|---|
| E1 | The branches share one TRN. | **Decided:** one organisation with an optional branch tag, built before 13b. |
| E3 | The user chooses for each receipt: issue an official receipt, or keep it for internal use. | **Partly open.** The choice is agreed. What "official" must mean, and for which country, is not. Receipts currently print "not an official tax receipt", and D7 put BIR receipts out of scope. |
| E4 | They will send a receipt sample. | **Open:** not received |
| E13 | They asked whether the question meant the system balance or money received. They would record each payment under its customer and choose bank or cash. | **Working assumption:** no deposit grouping in 13b. Each customer's payment is recorded separately. Revisit it with bank matching in Phase 16. |

They also asked to create their own bank, cash, card and other payment accounts, and to sort transactions by them. This mostly exists: an asset account marked as cash in the Chart of Accounts can be chosen on a payment. Two points remain:

- "Card" is not in the list of payment methods. Add it in 13b.
- Some of the example banks are Philippine, while the operation is in the UAE. An organisation has one currency, so a peso account cannot sit in a dirham organisation. **Open:** ask whether all the accounts use one currency.

Also ask:

- What account type "Card Collection" should be. The table leaves it blank; a clearing account that settles into the bank is the usual treatment.
- Whether "audit trail of user activities" (item 14) means changes to records, or also sign-ins and page views.
- Whether item 15 is complete. It has a "1." and nothing after it.

## Delivery phases

The order puts visible, low-risk changes first. Permissions come before banking so that reconciliation is built on the new model instead of being converted afterwards.

### Phase 12: Tax option, invoice layout, payment receipt (PDF 1, 2, 4)

**Needs:** E2, E3, E4.

- [x] Add `tax_mode` (`exclusive`, `inclusive`, `none`) to `pas_invoices` and `pas_recurring_invoices`, backfilled from `is_vat_inclusive`. Leave the old column unused for one release, then drop it (the drop is still to do).
- [x] `InvoiceTotalsCalculator` takes the mode. `none` charges no tax whatever rate a line carries.
- [x] Carry the mode through everything that copies an invoice: recurring schedules and generation, void-and-reissue, opening items. Check credit notes against a `none` invoice.
- [x] Replace the checkbox with a Tax dropdown above the lines on invoices, bills and recurring invoices. Show a tax amount per line. Disable the rate column for "No tax".
- [x] Fix the form's live total while there: it uses `Math.round`, the server rounds exact halves to even, so the preview can differ from the saved total by a centavo.
- [x] New invoice layout: title, header block, subtotal, tax by rate, total with currency code, due date, tear-off payment advice. Print the unit price net of tax, as in the sample; today a tax-inclusive price prints beside a net amount and the line does not appear to multiply out.
- [x] Rename "payment acknowledgement" to "payment receipt" in screens, PDF, email, filenames and document-numbering labels. **Keep the table, class and stored type names**: renaming those is risk with no user benefit.
- [x] Print the journal entry number on new receipts. Add preview and print. Show a watermarked draft preview for unposted payments, with no receipt number.

**Decisions used:** the recommended answers to E2, E3 and E4. The user told us to proceed on 28 December 2026. The client confirmed E2 on 31 December; E3 and the receipt sample for E4 are still open.

**Choices made while building:**
- A document with no tax prints "Invoice" where the school's title is "Tax invoice", because it charges none.
- Opening items became `none`. Their VAT belongs to the previous books.
- The recurring schedule form has the dropdown but no per-line tax amount: a schedule is taxed at the rate in force on the day it runs.
- A net unit price is rounded to the centavo, so on some tax-inclusive lines quantity × price can differ from the amount by a centavo or so. The amount is the figure that posts.
- The sales summary (VATable, exempt, zero-rated) stays on the invoice beside the totals, for Philippine returns.

**Still open:** the client's receipt sample, and their acceptance of both layouts.

**Watch:** issued PDFs are archived (`DocumentArchiveStore`) and issued receipts are immutable. Old documents must keep their old appearance.

**Accept when:** 899.50 inclusive at 5% gives net 856.67, VAT 42.83, total 899.50 on screen, in the PDF and in the ledger; the same sale entered three ways behaves as E2 defines; a previously issued invoice and acknowledgement render unchanged.

### Phase 13: Registers and bulk recording (PDF 3, 5, 6a)

Three parts, each its own pull request. **13a needs no client answer and can start now.**

#### 13a: Register totals and exports (PDF 5)

- [ ] Move the filters in `PaymentController::index()` into one `PaymentRegisterQuery`, used by the screen, its totals and every export, so they cannot disagree.
- [ ] Show the record count, total amount and total unapplied above the list, for the whole filtered set and not just the page.
- [ ] Export Receipts and Payments Out to Excel, CSV and PDF, reusing the format handling in `ExportsLedgerReports`. Columns: reference, contact, date, account, method, amount, unapplied, status, ledger entry number. The heading names the organisation, currency, period and filters.
- [ ] Total drafts, posted and voided payments separately, so a voided payment never inflates the figure.

**Accept when:** for every filter combination tested, the exported rows and totals equal the screen, including across more than one page.

#### 13b: Bulk recording (PDF 3, 6a)

**Needs:** the branch tag (E1), built first. E5, E6, E13 and E14 are answered well enough to start.

- [ ] "Receive payments" and "Pay bills" pages listing every open document. Columns: number, contact, date, due date, days overdue, original, paid, credited, outstanding. Filters: contact, reference, due date, status.
- [ ] Paginate and filter on the server; keep the selection and running total while the user moves between pages. Mark a document that is already on another draft payment.
- [ ] Editable amount per document, defaulting to the full balance. An amount received above the selected total is held as an advance, and only when one contact is selected, because otherwise nobody can say whose it is.
- [ ] Review step: account, date, method, and one line per contact showing the payment that will be created.
- [ ] `pas_payment_batches`: organisation, type, date, account, method, total, creator and a unique submission key. `pas_payments` gets a nullable `payment_batch_id`. The batch groups payments; it holds no balance and posts nothing itself.
- [ ] `RecordBulkPayments`: one payment per contact, composing `ApplyPaymentAllocations` and `PostPayment` inside one transaction. Repeating a submission key returns the first result instead of posting twice.
- [ ] Without posting rights, the same page saves the batch as drafts, which a poster can post together.
- [ ] Add "Card" to the payment methods.
- [ ] Summary page listing each payment, its receipt and its ledger entry, or an error naming the document that stopped the batch.

**Watch:**
- Drafts do not reduce an invoice's balance, so two drafts can target the same bill. `PostPayment` rechecks under lock and refuses; the batch must then roll back completely.
- The whole organisation row is locked while posting. Cap a batch (200 documents to start) and measure on MySQL.
- `PostPayment` refuses a date earlier than credit note activity on the invoice. One such invoice stops the batch, so check it at the review step.
- Voiding stays per payment. A batch is not voided as a unit.
- A currency filter is unnecessary, since each organisation has one fixed currency.
- A new monetary table needs `HasCurrency` and an entry in `OrganisationCurrency::TABLES`.

**Accept when:** selecting documents from three suppliers posts three balanced payments or none; submitting twice posts once; allocating above a balance is refused, including when someone else pays the document mid-review; a user without posting rights can only produce drafts.

#### 13c: Planned and expected dates

**Needs:** nothing. E12 is answered: wanted, and optional.

- [ ] Optional expected date and note on open invoices and bills, editable from the list without changing the issued document, with a filter and sort.

**Branches:** if E1 adds a branch tag, the filter joins both lists and both exports. Nothing in 13a has to be redone for it.

### Phase 14: Reports, drill-down and search (PDF 6b, 7, 8, 9, 10, 11)

**Needs:** E1; E7 for the tax summary only.

- [ ] **Account summary:** built on `LedgerReportService::trialBalance()`, not a second calculation.
- [ ] **Account detail:** for cash and bank accounts, label the columns Received and Spent as in the sample. Add transaction type, a link to the source document, attachments where they exist, and text search to the general ledger. When searching, keep each row's true running balance.
- [ ] **Dashboard links:** make the tiles clickable. Cash can cover several accounts, so it opens a combined cash view; receivables and payables open their ledgers.
- [ ] **Credit note report:** the requested columns, filters, totals and export.
- [ ] **Outstanding invoices:** summary by customer, drill-down to invoices, both exportable. Reuse the ageing bands in `ReceivablesService`.
- [ ] **Sales tax summary:** by treatment and rate, from document lines and credit notes, with a line reconciling it to the existing ledger-based tax report.
- [ ] **Global search:** a header search over contacts, invoices, bills, payments, credit notes and journal entries. Filter by type, match amounts exactly, limit results per type, and query only the types the user may view. Bank transactions join in Phase 16.

**Watch:** the comment at the top of `ReceivablesService` still says credit notes do not exist, although the code subtracts them; correct it in this phase. `ReceivablesService` uses each invoice's *current* balance. An "as of" date in the past would be wrong unless payments and credits are replayed by date, as the contact statements do. Either build that or offer today only.

**Accept when:** the account summary agrees with the trial balance; outstanding totals agree with the receivables control account, with opening items explained; tax totals reconcile to the VAT accounts; search never returns a record the user cannot open.

### Phase 15: Users and permissions (PDF 14)

**Needs:** E9, E10. Touches the whole application, so it gets its own release.

- [ ] Define permissions as `module.action` (view, create, edit, delete, approve, export) using the Spatie package already installed, which currently has roles but no permissions.
- [ ] Seed today's roles with exactly today's access, then switch policies from role names to permissions **with no change in behaviour**. About 150 role checks across `app/` are affected. Capture the current role-by-ability matrix as a test first.
- [ ] Update `WorkspacePermissions` and the sidebar at the same time.
- [ ] Add the requested predefined roles, then per-user grants and restrictions within one organisation.
- [ ] User management: create payroll-only users, invite and reset by email, edit, deactivate with immediate session loss.
- [ ] Extend login sync so it never overwrites roles set here. Today `AssignPayrollRoleOnLogin` reapplies the LMS mapping at each login.
- [ ] Audit every permission change.

**Watch:**
- `Gate::before` grants everything to a payroll-only user holding `platform-admin`. School administrators must never be able to assign that role, or grant more than they hold.
- Preparer and approver separation for payroll must survive any custom permission set.
- Roles are global today. Custom roles need to be scoped to an organisation, or one school's edit changes another's access.
- Restricting by department or branch filters rows, not pages. Treat it as a second step after E1.

**Accept when:** the before-and-after matrix for existing roles is identical; a Draft Entry user cannot approve by any route; a deactivated user is signed out; the last administrator cannot be removed.

### Phase 16: Bank accounts, transfers and reconciliation (PDF 12, 13)

**Needs:** E1, E8, the Card Collection answer, and approval to reverse the Phase 5 non-goal.

- [ ] `pas_bank_accounts`: type (bank, cash, card clearing), bank details with the account number encrypted, one-to-one with a cash-flagged chart account. The ledger remains the only source of balances.
- [ ] Fund transfers posted through `PostJournalEntry`, with an optional fee, corrected by reversal.
- [ ] Account page with balance, history, and reconciled and unreconciled totals.
- [ ] Statement import from CSV or Excel with column mapping, preview and duplicate detection, following the existing import pattern.
- [ ] Reconcile and unreconcile, singly and in bulk, with filters, status and audit trail; suggested matches by amount, date and reference.
- [ ] Keep a feed-ready source field on statement lines. No feed integration (E8).

**Watch:** posted journal lines are immutable. Reconciliation state goes in its own table keyed to the line, never as a column on it. Decide what happens when a reconciled payment is voided; the recommendation is to require unreconciling first. New monetary tables need `HasCurrency` and an entry in `OrganisationCurrency::TABLES`.

**Accept when:** a sample statement imports twice without duplicates; a completed reconciliation shows ledger balance, statement balance and an explained difference; bulk unreconcile restores the prior state and is audited.

### Phase 17: Manually added staff (PDF 15)

**Needs:** E1, E11. Independent of Phases 13–16, so it can move earlier if payroll is the priority.

- [ ] `pas_staff` for payroll-owned identity: name, employee number, department, designation, status. LMS tables stay read-only.
- [ ] `lms_staff_id` becomes optional on employee profiles and payslips; each profile has exactly one of LMS staff or payroll staff.
- [ ] One staff-identity resolver, replacing direct LMS lookups in the directory, preview, payroll runs, payslips, reports, bulk import and export. `lms_staff_id` appears in about 29 files.
- [ ] "Add staff" form covering the requested fields, including payroll effective date, existing allowances and deductions, and bank details.
- [ ] "Link to LMS staff" action (E11).

**Watch:** historic payslips must keep the name they were issued with. Confirm how a mid-period effective date is prorated, using the existing hire-date rules.

**Accept when:** a manual employee goes from creation through run, approval, payslip, ledger posting and reports; existing LMS employees' results are unchanged; linking to the LMS does not duplicate anyone.

## Applies to every phase

- Migrations only add or relax columns, and are tested under Pest. `LmsReadOnlyTest` and `MigrationSafetyTest` run after each.
- Each new page gets its policy, `WorkspacePermissions` key and navigation entry.
- Money stays in integer centavos. New statement code joins `StatementFloatAuditTest`.
- Locking behaviour (bulk posting, reconciliation) needs a check on a dedicated MySQL test database; SQLite does not prove it.
- Phases 6–11 still have client acceptance open. Agree whether that closes first, so new layouts are not accepted against moving documents.

## Next step

1. Merge Phase 12 (pull request #6) and 13a (pull request #7).
2. Build 13c. It needs no further answers.
3. Build the optional branch tag (E1), then 13b.
4. Get the remaining answers: what an official receipt must be (E3), the receipt sample (E4), and whether all bank accounts use one currency.
