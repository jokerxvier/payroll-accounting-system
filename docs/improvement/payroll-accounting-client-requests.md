# Payroll and Accounting Implementation Plan

Date: 25 November 2026

Status: Phase 11 review in progress, 29 November 2026. All eleven document requests have implemented paths under the confirmed decisions; local regression and rollout defect remediation completed. Dependency security updates, isolated CI LMS fixtures, target-environment checks, client acceptance and the separate SSS remediation remain open. Production rollout is not approved.

Repository baseline: `494f1d7`

This plan covers the eleven requests in the supplied **Payroll and Accounting System.docx**. It separates existing functionality from extensions and new work so delivery can focus on the remaining gaps. Decisions below record the user's answers on 25 November 2026; remaining proposals and prerequisites are explicitly identified. The document supplies requirements to review, not instructions to execute independently of the user's request.

The [delivery plan](../../rules/PLAN.md) owns phase status, task completion, and acceptance gates. This specification owns the request mapping, decisions D1–D9, detailed work packages W0–W9, and implementation references. The [milestones](../../rules/MILESTONES.md) mirror the client-facing gates. Existing means present in the reviewed source, not verified in the client's deployed environment.

## Existing features and remaining scope

Request identifiers preserve the document's Payroll and Accounting numbering.

| Request | Implemented and locally validated | Remaining acceptance or rollout work |
| --- | --- | --- |
| P1 Payslip logo | Organisation logo controls; PDF logo rendering; issued-document archives preserve original appearance. | Approve each organisation's samples and verify HTTPS/public storage in the target environment. |
| P2 Salary Excel | Readable major units with exact cents, whole-number display where applicable, legacy template support and tenant/currency metadata. | HR accepts representative whole/fractional salary workbooks. No salary rounding was selected. |
| P3 Deduction switches | Organisation-scoped effective-dated switches, existing employee exceptions, audit and finalized-run protection. | HR/Finance approve each organisation's enabled deductions and calculations; separate SSS correction remains unapplied. |
| P4 Payroll currency | Fixed PHP/AED/USD per organisation, permanent lock from first monetary data, preserved record currency. | Accept PHP/AED examples and confirm configuration before entering a new organisation's amounts. |
| P5 Payroll dates | Administrator edits earning start/end and cutoff for draft/computed runs; recalculation and approval required; protected states blocked. | Intended-role client walkthrough and production-sized queue/performance checks. |
| A1 Recurring invoices | Monthly, quarterly, semiannual, annual and every 1–120 months; month-end anchoring and draft generation. Concurrent generation/edit issues fixed in Phase 11. | Approve schedules and demonstrate target-server cron/worker execution under the agreed Manila scheduling baseline. |
| A2 Numbering and credits | Tenant-specific prefixes, sequences and starting numbers; simple invoice-linked customer credits; existing references retained. | Finance accepts numbering and credit/tax/allocation examples. Official document numbering and supplier credits remain outside scope. |
| A3 Bulk contacts/suppliers | Template, preview and code-based import; Phase 11 binds previews to their school and rechecks account ownership on confirmation. | Accept a representative client worksheet and duplicate/update behavior. |
| A4 Statements | Separate customer/supplier business-date statements, existing opening invoices/bills, credits/advances, frozen PDF/Excel versions. | Finance approves reconciled opening examples and statement appearance; unresolved legacy evidence blocks affected issuance. |
| A5 Currency indicator | Code by default, optional symbol or amount-only display; documents/workbooks retain explicit currency identity. | Approve display samples for both launch organisations. |
| A6 Invoice/receipt email | Invoice and customer-payment acknowledgement PDFs, editable recipient, manual send/resend; Phase 11 protects invoice status from stale sends. | Authorised test inbox, verified sender and actual attachment delivery in the target environment. Payment acknowledgement is the agreed receipt scope. |

The fixed-currency boundary, exact fractional salaries, editable date fields, internal references, payment acknowledgements and preserved issued copies are the user's confirmed refinements. The document does not request a new UAE statutory engine, official receipts, supplier credits, cash refunds or an opening credit/advance import.

## Decisions required before coding

Resolve the decisions for the affected package before starting it. Unrelated agreed work can proceed. The user confirmed the scope below; the client product owner owns acceptance, payroll/accounting owners must approve business examples, and Dev owns implementation and migration checks. Named acceptance participants are still to be supplied.

| Decision | Recorded outcome, 25 November 2026 | Remaining detail or prerequisite | Affected work |
| --- | --- | --- | --- |
| D1 Currency scope | **Confirmed:** one fixed currency per organisation, initially PHP/AED/USD, shared by payroll and accounting; no FX conversion. Lock permanently from first saved monetary data, including salary amounts, recurring templates, and draft financial documents. Existing amounts remain PHP without conversion. Default to currency codes, with optional symbol/amount-only display; amount-only documents identify currency in the heading and spreadsheets retain currency metadata. | Atomic locking and safe onboarding implemented; approve display samples and enabled-contribution/payment compatibility in the target environment. | W1 currency contract; W3 and financial outputs |
| D2 Organisation deduction controls | **Clarified:** Philippines and UAE are required together for the requested currency and deduction controls. Administrators enable/disable existing benefits and statutory deductions for their own organisation. The UAE example explains why these controls are needed; it does not commission a complete UAE statutory payroll engine. | Confirm each organisation's enabled deductions and representative calculations. WPS, new pension schemes, end-of-service engines and other UAE-specific modules require separate scope agreement; jurisdiction/coverage research for those modules is not an entry gate for W4. | W4 settings and joint acceptance of the requested controls |
| D3 Excel amounts | **Confirmed:** `5900000` → `59,000`, preserving `5900050` → `59,000.50`; no salary rounding; existing templates remain accepted. | Legacy/new schemas, metadata and exact decimal validation implemented; approve representative workbooks. | W1 |
| D4 Payroll dates | **Confirmed:** administrators may edit earning-period start/end and cutoff only when every affected run is draft/computed; recalculation required. Block computing, pending approval, approved, posted, and voided runs. | P9-1–P9-5 confirmed and implemented locally: calendar/overlap rules, informational approval cutoff, refreshed inputs and required approval. No payment-date field; existing roles and execution history preserved. Client acceptance remains. | W5 |
| D5 Recurrence | **Confirmed:** semiannual and custom every N months, retaining month-end handling and draft generation with manual approval. | Preserve existing catch-up/retry behavior. Current Manila scheduling remains the baseline; confirm any UAE timezone requirement before country acceptance. | W2 |
| D6 Numbering | **Confirmed:** configurable internal references assigned when drafts are created; preserve existing numbers. | Defaults implemented with `INV`, `BILL`, `CN`, `PA` and `SOA` internal references; Finance accepts examples. No official issuance-number scheme. | W6; W7/W8 references |
| D7 Credit notes and receipts | **Confirmed:** customer credit notes and PDF/email payment acknowledgements from posted payments. Supplier credits, cash refunds, and official receipts are outside this release. | Finance must approve credit/tax/allocation examples and acknowledgement layout and void behavior. | W7/W8; credit integration in W9 |
| D8 Statement contents | **Confirmed:** PDF and Excel; opening balance, dated activity, payments/credits, advances, closing balance. Keep receivables/payables separate. Regenerate by business date through the cutoff, including later-entered backdated entries; archive issued copies. | ST1–ST4 confirmed and implemented locally; Finance approval of reconciled customer/supplier examples remains. | W9 |
| D9 Access and appearance | **Confirmed:** administrators manage settings, numbering, and payroll dates; authorised payroll/accounting staff handle credits/acknowledgements; auditors read-only; actions scoped and audited. Phase 8 refines shared-rate authority: only platform administrators maintain shared national rates; organisation administrators manage their own applicability and documented exceptions. Issued documents retain original appearance; new/draft documents use current settings. | Preserve maker/approver separation and other existing role boundaries. Named acceptance participants, test organisation/inbox, and approved samples remain pending. A dedicated Payroll Approver role was discussed but not selected. | Permissions, W3 document history, and acceptance |

**Scope clarification, 25 November 2026:** the user restated the Word document's enable/disable requirement after questioning the expanded country-policy plan. Phase 8 delivers currency selection/display and organisation-level controls over existing deductions. The earlier UAE jurisdiction, coverage, WPS, pension and end-of-service questions were additional proposals, not document requirements or prerequisites for these controls. Previously confirmed currency/history safeguards, shared-rate permissions, documented exceptions and the separate SSS correction remain recorded. Currency selection does not automatically change deduction switches or reinterpret a Philippine table's monetary thresholds.

Multi-tenancy remains mandatory. Currency, contribution applicability, numbering, branding, document archives, and role checks belong to the active organisation; a PHP tenant and an AED tenant can coexist without sharing settings or balances. The local validation account is `platform-admin`, with cross-organisation access. Existing `super-admin` users approve/post payroll within their organisation; payroll officers and HR prepare/submit it. Accounting draft/manage permissions remain distinct from ledger approval permissions. A future approver role would also require updating the LMS login mapping, which currently replaces mapped role assignments on login.

## Phase 6 validation record

Validated locally on 25 November 2026 against `494f1d7` plus these planning changes. No feature code changed. This is engineering evidence, not client or production sign-off.

| Area | Automated evidence | Local UI evidence |
| --- | --- | --- |
| Logos and document rendering | 43 Pest tests across organisation settings, `SchoolLogo`, payslip and invoice document suites | Current logo and upload/removal controls visible in organisation settings |
| Customer/supplier import | 14 Pest tests; 10 Vitest tests | Template/export links, worksheet upload, and validation entry point visible |
| Existing recurrence | 61 Pest tests across controller, generation, and date suites | Existing schedules listed; invoice form offers monthly/quarterly/annual recurrence and describes draft-only generation |
| Invoice email | 36 Pest tests | Existing sent invoice offers resend; dialog allows recipient editing and was cancelled without sending |
| Exemptions and payroll | 42 Pest tests; 14 Vitest tests | Employee quick edit exposes SSS, PhilHealth, Pag-IBIG, and withholding exemptions; closed without saving |

**Results:** 196 Pest tests passed (691 assertions) and 24 Vitest tests passed. PHP 8.4.18 used `APP_ENV=testing`, SQLite `:memory:`, array mail/cache, and synchronous queues. Some employee tests read the local LMS database; no LMS writes were requested. Frontend tests ran on Node 24.11.0; CI specifies Node 22. The UI smoke used the existing compiled assets, not a fresh build. No business records were changed through the UI, schedules executed, or real mail sent.

Pest suites: `tests/Feature/Admin/{OrganisationControllerTest,ContactImportTest,RecurringInvoiceControllerTest}.php`, `tests/Feature/Services/SchoolLogoTest.php`, `tests/Feature/Accounting/{GenerateRecurringInvoicesTest,SendInvoiceEmailTest}.php`, `tests/Unit/Models/RecurringInvoiceDatesTest.php`, `tests/Feature/Services/Payroll/{PayrollComputationServiceTest,GeneratePayrollRunActionTest}.php`, `tests/Feature/EmployeeProfileUpdateTest.php`, `tests/Feature/Payslips/PayslipDocumentTest.php`, and `tests/Feature/Invoices/InvoiceDocumentTest.php`. Vitest suites: employee `edit-sheet.test.tsx`, `employee-row-editor.test.tsx`, and accounting contacts `import.test.tsx` under `resources/js/`.

### Findings and remaining acceptance

| Finding | Evidence and consequence | Owner / next step |
| --- | --- | --- |
| Clean frontend installation — resolved in Phase 7 | Original `npm ci` rejected missing `recharts` 3.8.0 and related lock entries; Phase 6 tests used temporary dependencies. Phase 7 repaired the lock with no existing version changes and verified a clean Node 22 install/build. | Closed locally; use the repository lockfile during deployment. |
| Logo URLs need configuration correction | Public storage link exists and logo loads, but HTTPS pages request an HTTP logo URL and produce mixed-content warnings. No JavaScript errors observed in the inspected flows. | Deployment: align public asset/application URLs with HTTPS; repeat logo/mail checks. |
| Actual scheduler/worker operation unverified | `schedule:list` includes daily recurring generation at 19:00 UTC; local Horizon is inactive and the local queue is synchronous. Schedule configuration does not prove cron execution; existing due dates were not advanced. | Deployment: verify scheduled execution and intended queue workers in the target environment under the existing Phase 5 prerequisites. |
| Real email delivery unverified | Local SMTP points to a Mailtrap test service with a placeholder sender; automated mail tests fake delivery. | Client/Deployment: provide an authorised test inbox and configured sender, then verify actual delivery and attachments. |
| Issued-document appearance is new work | Current invoice/payslip rendering reads the current organisation logo; replacing a logo deletes the previous file. Existing generated PDFs alone do not guarantee stable re-rendering or resend. | W3: preserve issued artifacts or immutable branding/template snapshots and referenced assets; W8/W9 consume this for acknowledgements and statement archives. |
| Organisation settings and client acceptance remain open | Intended-role client walkthrough, enabled-deduction examples and deployed-version comparison have not happened. Earlier country-engine prerequisites were superseded by the scope clarification above. | Client HR/Finance + Dev: approve the requested currency/deduction behavior for both organisations; existing-feature acceptance remains open. |

The original logo, import, exemption, recurrence, and invoice-email features remain existing functionality. Their local checks passed within the limits above. Preserving issued appearance is an agreed extension; deployment findings are not replacement feature builds. Phase 7's core salary/recurrence scope is settled; D2 now tracks organisation deduction controls and their acceptance, rather than new UAE statutory modules.

## Phase 7 implementation record

Implemented on 25 November 2026 following the user's explicit instruction to repair the lockfile and start W1/W2. Changes remain local pending review; no commit or deployment was requested.

- **Dependencies:** repaired `package-lock.json` using Node 22.23.2/npm 10.9.8. A clean `npm ci --ignore-scripts` and production build pass. Existing package versions and `package.json` are unchanged; `.npmrc` already disables lifecycle scripts.
- **Salary Excel:** version 2 uses numeric `basic_salary` cells with whole/fractional display formatting, plus `template_version`, `currency`, and `organisation_id`. Exact integer minor-unit storage remains unchanged. Legacy `basic_salary_centavos` templates still import; mixed schemas, invalid grouping/precision, scientific text, overflow, and wrong currency/organisation produce row errors. Blank salary cells mean no change. Import confirmation is bound to its preview tenant, and the preview displays salaries in major units. Currency is explicitly PHP until Phase 8 adds tenant currency settings.
- **Recurrence:** added semiannual and custom every 1–120 months in invoice creation, schedule editing, and list labels. Dates retain the original day anchor, existing annual/monthly claim keys remain unchanged, the manually created invoice still consumes the first period, and generated invoices remain drafts. The existing twelve-period catch-up limit and pause/resume behavior remain.
- **History protection:** after any consumed period, cadence, interval, start date, and day cannot change, including for platform admins. Pause the old schedule and create a new one for a different cadence. Template lines, end date, and active state remain editable. Updates and generation take the same schedule-row lock; generation re-reads current values and claims within each period transaction. Unused schedules may change cadence with a recalculated next date.
- **Database:** additive nullable `interval_months` column; no backfill or changes to existing schedule dates/claims. Applied to the local database after reviewing the migration SQL. Apply this migration before deploying the updated controls elsewhere.

Validation: 205 focused Pest tests (622 assertions), 53 Vitest tests, PHPStan, TypeScript, affected-file ESLint/Pint/Prettier checks, and production build. Pest uses SQLite in memory; LMS guardrail tests read the local LMS and verify writes are refused. Real XLSX round trips cover whole/fractional/zero/maximum salaries. Browser inspection uses rebuilt local assets and unsaved forms; no payroll or invoice records are created through it.

Remaining acceptance: client sample workbooks/schedules and true concurrent generation/update checks on a dedicated MySQL test database. SQLite tests and explicit locking do not prove MySQL concurrency. Any requested timezone changes need explicit agreement. Phase 7 does not complete Phase 6 client acceptance or introduce AED/USD currency support.

## Phase 8 review and decisions

Initial review on 25 November 2026, followed by the implementation authorised that day. The table below records the pre-implementation findings. Phase 7 work remains intact. The implementation record below distinguishes delivered code from database activation and client acceptance.

### Existing foundations and gaps

| Area | Existing behavior | Phase 8 work |
| --- | --- | --- |
| Money and tenant settings | Integer minor-unit arithmetic, exact decimal parsing, and existing tenant isolation. `Money` carries no currency; `School` has no currency/country policy fields. | Persist currency identity, guard linked amounts, and permanently lock the chosen tenant currency atomically with first monetary data. |
| Screens, exports, payments | Reusable React formatter accepts an optional currency, but defaults to PHP; compact charts, PDFs, email, salary metadata, Stripe and PayMongo checkout contain fixed PHP/peso values. Gateway events discard currency. | Apply tenant/record currency throughout, retain numeric spreadsheet cells, and verify checkout, webhook, fee and settlement currency agreement. |
| Issued documents | Invoice PDFs are regenerated from current organisation/contact data. Payslip output reads current branding and employee identity; temporary bulk PDFs are not an immutable issued archive. Replacing/removing logos deletes old files. | Freeze issued identity, branding, display and template inputs; preserve original artifacts and referenced assets. Define issuance boundaries and reconstructed legacy copies explicitly. |
| Contribution engine | Shared, effective-dated tables and five reusable calculation strategies; employee exemptions; ordered deductions and employer shares. Registry selection has no currency/tenant applicability filter. | Add organisation enable/disable settings around the shared catalog and validate enabled tables against currency. Missing configuration for an enabled deduction must stop calculation; an explicitly disabled deduction is intentionally omitted. |
| Payroll history | Payslips retain totals, audit lines, and applied exemption codes. Jobs read live profiles/rules and can update existing slips without a run revision/state guard. | Capture calculation inputs and exact policy/rate versions; reject stale job writes and callbacks. Coordinate the same revision mechanism with Phase 9. |
| Onboarding and permissions | New schools copy default-school allowance, deduction, chart and tax catalogs. School HR/payroll staff can maintain the global statutory catalog. | Prevent PHP amounts and Philippine defaults from silently becoming UAE data; distinguish shared-rate authority from tenant settings authority. |

### Philippine rule assessment

The following describes the repository's configured rules, not a completed statutory certification:

- **SSS defect confirmed:** `StatutoryContributionSeeder::buildSssBands()` uses 5% employee and **9% employer**. The saved local table has the same values; local posted runs exist. [SSS publishes 5% employee and 10% employer from January 2025](https://www.sss.gov.ph/pay-contribution), plus the separate employer EC amount. At the PHP 35,000 salary-credit ceiling, the current employer share is PHP 3,150 instead of PHP 3,500 before EC. This comparison does not establish which historical runs used that row. The seeder skips existing rows, so a seed-code fix alone cannot repair saved settings. Rate correction and affected-run reconciliation need a tracked remediation; never silently rewrite posted history.
- **BIR:** monthly/semi-monthly 2023+ bracket tables exist; their listed rates and bases correspond to [RR 11-2018 Annex E](https://bir-cdn.bir.gov.ph/local/pdf/Annex%20E%20RR%2011-2018.pdf). The seed's source note cites a different annex and should be corrected. Full salary-component, rounding, annualisation and sample-payroll acceptance remain separate checks.
- **PhilHealth:** configured 5%, PHP 10,000 floor/PHP 100,000 ceiling, equal employee/employer shares. These parameters match the [official January 2025 advisory](https://www.philhealth.gov.ph/advisories/2025/PA2025-0002.pdf); applicability for each release period and employee category still requires the reviewer.
- **Pag-IBIG:** configured 1% employee up to PHP 1,500, otherwise 2%; employer 2%, PHP 10,000 maximum basis from February 2024. The raised cap and usual PHP 200 employee/employer amounts are supported by [Pag-IBIG's guidance](https://pagibigfund.gov.ph/Membership_RegularSavings.html). Approve low-income, joining/leaving and optional additional-contribution examples separately.
- **Calculation semantics require confirmation:** every contribution tagged `gross_pay` currently uses full monthly basic salary, excluding allowances and prorating. SSS's published basis refers to remuneration, so salary components need a rule-specific review. All non-bracket contributions are halved for semi-monthly runs. Rates use earning-period end with an exclusive end to each effective-date range. An employee exemption removes employee, employer and EC shares and changes the subsequent withholding base; it has no reason/effective-date fields. These behaviors cannot become UAE defaults merely by changing currency.

Validation: **240 existing Pest tests passed (742 assertions)** across money, strategies, payroll computation, effective dates, seed shape, permissions, organisation settings, gateway drivers and PDFs/logos; **33 Vitest tests passed** across contribution screens/forms. Backend writes were confined to SQLite in memory; a separate read-only local query inspected SSS bands and aggregate run statuses. No production database, real payment, or email delivery was tested. Passing tests do not validate official rates: the current SSS seed tests check table shape, not the employer percentage.

### Decision register for Phase 8

Recommendations below are proposals until confirmed; retain D1/D2/D9 decisions already accepted.

| ID | Decision / recommendation | Status |
| --- | --- | --- |
| P8-1 | Lock currency permanently on the first saved monetary data, including salary amounts, recurring templates and draft financial documents; backfill existing values as PHP without conversion. Choose currency before monetary catalog setup. | **Confirmed** |
| P8-2 | Currency code by default (`AED 59,000.50`); allow symbol/amount-only presentation while retaining currency identity in document headings and spreadsheet metadata. Keep presentation distinct from calculation currency. | **Confirmed** |
| P8-3 | Earlier proposal to collect UAE jurisdiction, pension authority and nationality coverage for a country-specific calculation engine. Organisation administrators instead select which existing deductions apply under D2. | **Outside current scope**; not a prerequisite for currency or deduction switches |
| P8-4 | Platform administrators maintain shared national rates; organisation administrators maintain only their own applicability and documented exceptions. Preserve auditor/read permissions and update navigation to match the agreed authority. | **Confirmed** on 25 November 2026 |
| P8-5 | Separate administrator-recorded non-applicability (both shares absent) from employer payment of an employee share (liability remains). Require reason/effective date and recompute dependent tax from the approved treatment. The administrator determines applicability; this feature does not add an automatic legal-eligibility engine. | **Confirmed** on 25 November 2026; approve examples for selected treatments |
| P8-6 | Correct SSS through a tracked rate/data revision, recalculate eligible draft/computed runs, and reconcile past differences through Finance-approved adjustments without replacing posted history. Determine remediation scope from the impact review, not merely today's date. | **Correction approach confirmed** on 25 November 2026; impact review and specific adjustment approval remain outstanding |
| P8-7 | Select policy by period end unless an approved rule specifies otherwise; version the selected inputs/rates per run. Later settings apply through explicit draft/computed recalculation; computing, pending-approval, approved, posted and voided runs must not change under queued jobs. | **Implemented as the existing-lifecycle default under the 25 November implementation instruction; client acceptance pending** |
| P8-8 | Preserve invoice/bill originals from approval and payslip originals from payroll posting; earlier PDFs are marked Draft. Re-download/resend serves archived originals. Keep void history and identify reconstructed legacy copies where no original exists. | **Implemented as the existing-lifecycle default under the 25 November implementation instruction; client acceptance pending** |
| P8-9 | The proposed USD-payroll restriction assumed a new country-specific engine and was not accepted. D1 retains PHP/AED/USD currency selection. Validate the currency of each enabled existing table; never relabel PHP thresholds as AED/USD or introduce FX conversion. | **Earlier proposal withdrawn** under the clarified scope |
| P8-10 | Retain manual same-currency payments and existing supported online paths. Refuse unsupported checkout/webhook/settlement currency combinations clearly. Additional AED/USD gateway enablement requires a separate agreed merchant/path and verification. | **Currency safety in scope; new online payment paths not selected** |
| P8-11 | WPS/bank export integration, new UAE pension calculations, end-of-service engines, new leave/overtime rules, timezone changes and Arabic/bilingual documents were additional proposals. | **Outside current scope unless separately requested** |

Background research for any separately commissioned UAE modules: [GPSSA](https://www.gpssa.gov.ae/pages/en/media-center/news/gpssa-insureds-contribution-payment-may-be-extended-15th-day-each-month), [UAE wage-payment guidance](https://u.ae/en/information-and-services/jobs/employment-in-the-private-sector/payment-of-wages), and [MOHRE's labour law](https://www.mohre.gov.ae/assets/download/4224b3b5/Federal%20Decree-Law%20No.%2033%20of%202021%20Regarding%20the%20Regulation%20of%20Employment%20Relationship%20and%20its%20amendments_638990571068264034.pdf.aspx). These references are not additional product requirements. [Stripe's currency documentation](https://docs.stripe.com/currencies) informs currency safety for existing payment paths.

Recommended implementation order: resolve the affected remaining decisions; establish tenant currency/onboarding and immutable record identity; centralise formatting/import/payment checks; preserve issued documents; add organisation contribution switches and calculation-history protection; remediate SSS with reconciliation; then validate currency and enabled/disabled deduction examples for the Philippine and UAE organisations. New country-specific modules are not prerequisites for this work.


### Phase 8 implementation record

Implemented on 25 November 2026. These changes are in the working tree; they have not been deployed or committed.

- **Currency:** organisations choose PHP, AED or USD before monetary setup. First monetary persistence locks currency permanently, including salary profiles, allowances, recurring templates and draft documents; deleting those records does not unlock it. New-organisation creation accepts currency before catalog cloning. Monetary records retain currency and reject mismatched linked records. Four additive migrations preserve existing values as PHP, add policy snapshots and document archives, and backfill permanent locks; no exchange-rate conversion occurs.
- **Display and Excel:** tenant-scoped React context and PHP formatters support code (default), symbol and amount-only display. Amount-only pages/documents identify currency once; exports retain currency metadata and numeric cells. Salary templates carry tenant currency; unlabelled legacy centavo files remain PHP-only. Preview confirmation checks both tenant and currency.
- **Deductions:** organisation administrators save append-only, effective-dated decisions with reasons. Switches remain independent of currency. Disabled contributions omit employee/employer/EC shares; employer-paid employee shares remain liabilities and affect the dependent taxable basis. Existing employee exemptions still apply. Enabled tables with incompatible currency or missing configuration stop computation. Upcoming decisions appear in settings; shared-rate writes are platform-admin only.
- **Payroll history:** period end selects policy. Generation freezes the selected rates, period, exemptions, audit lines and computed employee results. Later settings apply when payroll is explicitly generated again; existing computed/finalized results do not change silently. School/run locks and calculation revisions guard queued writes, completion, failure and state transitions. The existing computed-to-posted demo path is retained.
- **Issued documents:** invoice/bill approval and payroll posting capture encrypted, immutable PDF bytes, HTML and metadata. Download/resend uses the archive; earlier logos remain available. Legacy copies without an archive are labelled reconstructed, and voided copies are labelled without replacing the original. Archive audit records exclude sensitive document payloads.
- **Payments:** manual same-currency payments remain supported. Existing online checkout stays PHP-only. Unsupported checkout and missing/mismatched payment or fee currency are refused before recording money; no new AED/USD provider path was enabled.
- **SSS:** the fresh-install 2025 schedule now uses 10% employer plus 5% employee. `php artisan payroll:correct-sss-2025` is review-only by default. Explicit `--apply --actor=<native-platform-admin-id> --reason="..."` repairs only an exact untouched legacy seed, audits before/after, and marks affected computed runs draft for regeneration. It refuses affected computing runs, skips custom/superseded schedules and preserves finalized results. The saved local table has not been changed. The local dry run identified legacy rate row 2 and six posted runs (6, 9, 10, 11, 12, 13) in organisation 1; all are preserved. Applying the separate repair and Finance-approved historical adjustments remain outstanding.
- **Operational limits:** calculation now happens before queued persistence, and issuance renders PDFs inside its transaction. Large payrolls need performance acceptance. SQLite exercises locks' surrounding guards but does not prove MySQL contention behavior. Existing document reconstruction cannot establish the original pre-archive appearance.
- **Validation:** 2,033 backend tests passed, 7,946 assertions, one skipped; 515 frontend tests passed. PHPStan, TypeScript, Pint, touched frontend lint/format checks, production build and whitespace checks passed. Coverage includes SQLite migration preservation, tenant switches, currency locks, salary metadata, gateway refusals, contribution policies, stale jobs, archives and database-safety guardrails.
- **Local activation and validation (25 November 2026):** all four `2026_11_25_08*` migrations applied to `payroll_acct_db` in batch 27 after explicit user approval. The initial MySQL attempt exposed an overlong generated index name; the unrecorded migration now uses a short name and resumes safely from an existing table, foreign key or snapshot column. Three new isolated SQLite cases cover fresh installation and partial recovery, including preserved sentinel rows and index-name length. No table was dropped or migration manually marked complete.
- **Data reconciliation:** SHA-256 fingerprints of all pre-existing columns matched before/after migration and after the live walkthrough: 542 rows across 20 tables, including schools, salaries, transactions, references, rate tables, five computed runs and six posted runs. Both organisations retained PHP and received permanent currency locks. No policy decisions or archives were added by validation, and no saved SSS rate or payroll result changed.
- **Post-activation evidence:** 125 focused backend tests passed (441 assertions), including migration recovery, organisation settings/isolation, policy/history, Excel, gateway refusals, archives and database safety. PHPStan, Pint and whitespace checks passed. The corrected currency-display examples passed seven frontend tests, TypeScript, ESLint and formatting; the production build passed. The earlier full regression counts above remain the broader implementation evidence.
- **Live walkthrough:** both organisation settings pages rendered; the currency selector was locked, deduction controls remained independent, and an unsaved switch change did not carry across tenant selection. The original tenant selection was restored. Saving unchanged settings succeeded without inserting a policy or changing existing data. Payroll, invoices, employees and contribution-table pages returned HTTP 200 with PHP display and no JavaScript errors. The settings page fit a 390px viewport without horizontal overflow. Existing HTTP-logo URLs produced browser mixed-content upgrade warnings under HTTPS; these did not prevent loading.
- **Remaining acceptance:** client payroll/document examples, large-run performance and isolated MySQL contention acceptance, separate SSS repair/Finance reconciliation, and deployment sign-off. Phase 8 local activation is complete; no production deployment or commit was performed.

## Phase 9 review and decisions

Reviewed on 25 November 2026. The user subsequently confirmed all five recommendations and authorised Phase 9 implementation. D4/D9 already settle administrator-only earning-period start/end/cutoff editing, recalculation, tenant isolation and protection whenever any affected run is computing, pending approval, approved, posted or voided. Period code/frequency and processing timestamps are outside the date editor; no payment-date field or return-to-draft workflow is selected.

### Baseline features and identified work

| Area | Existing behavior | Phase 9 work |
| --- | --- | --- |
| Period controls | Creation accepts start/end/cutoff; the existing editor changes status only. Super-admins manage periods; platform administrators have a global permission override within the selected tenant. | Validated date-edit action/form, per-period eligibility, affected-run summary and blocking reasons. Enforce state/tenant rules inside the action so permission overrides cannot bypass them. |
| Calendar validation | Monthly spans are 28–31 days; semi-monthly spans are 13–16 days. Neither calendar boundaries nor overlapping periods are checked. First-half deductions apply only when the start day is 1. | Apply agreed rules to creation and earning-date edits. A shifted first-half window must not silently become second-half deductions. Preserve existing records rather than normalising them automatically. |
| Cutoff | Optional informational approval deadline; not passed into calculations. No relationship constraint or deadline enforcement. | Confirm meaning and validation; display in run context and date-change audit information. |
| Calculation/history | Phase 8 freezes results/policy/period and checks tenant, status and calculation revision in jobs/callbacks. Generation creates another run. | Coordinated period revision, invalidation and recalculation of every affected eligible run; obsolete computed runs must not remain postable. |
| Documents | Posted PDFs are archived. Draft payslip views read the live shared period; bulk PDF jobs and ZIP publication lack revision guards. | Render the calculation's date context, suppress stale draft output, invalidate ZIP pointers and reject obsolete PDF publication. Keep issued archives unchanged. |
| Lifecycle | Posting closes a period; status can be manually reopened. Submit/approve endpoints exist, but controls are hidden and computed runs can post directly. Demo deletion allows any status and can reopen a posted period. | Check every related run regardless of the period's open/closed label. Block protected-run deletion under the confirmed history requirement. Resolve approval bypass explicitly; retain existing roles. |
| Feedback | No date editor, recalculation/retry control or stale-result warning. Generate options can include computing/pending-approval periods rejected by the backend. | Align UI/backend eligibility; show progress/failure and block stale submission/posting/downloads. |

### Confirmed Phase 9 decisions

The user confirmed all five recommendations on 25 November 2026.

| ID | Recommendation and consequence | Status |
| --- | --- | --- |
| P9-1 Calendar | Use calendar months and halves (1–15, 16–month-end) for new/edited earning windows. Shifted cycles such as 26th–25th need an agreed deduction-cycle assignment; existing day-span validation is insufficient. | Confirmed |
| P9-2 Overlap | Reject new/edited earning windows overlapping another period in the same organisation, across both frequencies: generation includes every active employee. Recalculations reuse the same period; existing overlaps remain unchanged. | Confirmed |
| P9-3 Cutoff | Retain an optional approval target on/after period end, without blocking late approval. Attendance cutoff semantics or enforced deadlines would add behavior absent today. | Confirmed |
| P9-4 Recalculation inputs | Refresh the active employee list and current salaries/allowances/deductions; select contribution policy/rates by revised period end as in Phase 8. Warn that amounts may change beyond date effects. Keeping previous employee inputs needs additional snapshots: saved results alone cannot recalculate arbitrary dates. | Confirmed |
| P9-5 Approval | Require existing submit → administrator approval → post and expose its controls. No new role is proposed. | Confirmed |

### Agreed implementation approach

1. Add validation and tenant-scoped eligibility; audit actor, reason, old/new dates and affected runs. Keep code/frequency unchanged. Editing an unused period does not create payroll.
2. Lock organisation → period → affected runs, recheck states and prepare fresh snapshots. Prefer retaining run IDs with new calculation revisions. Preparation failure rolls back the edit; successful invalidation commits before dispatch. Remove or revision-filter old payslips so finalization cannot aggregate obsolete results. Preserve execution history and record real recalculation events without backdating timestamps.
3. Guard computation, submit/approve/post, protected deletion and PDF/ZIP publication against obsolete revisions. Queued recalculation failure remains non-postable with a retry path. Reopening a period cannot override protected-run checks.
4. Add the date form, affected-run warning, progress/retry controls and agreed approval UI. Test all blocked states, shared periods, tenant boundaries, stale requests/jobs/PDFs, failure, effective-date boundaries and posting/edit/delete races.

### Baseline review validation

- **134 existing backend tests passed, 335 assertions:** period creation/status permissions, date value objects, generation, lifecycle/automatic closing, policy snapshots/stale jobs, tenant scoping and queue isolation. Explicit SQLite `:memory:` settings were used; no local MySQL migrations or resets ran.
- **Live read-only inspection:** period list and creation screen returned HTTP 200; the edit dialog contains status only. The default organisation already has overlapping July periods, including a 1–30 July monthly window. No dates, statuses or payroll records were saved. No JavaScript errors appeared on these screens.
- At review time, no dedicated Vitest coverage existed for these period/run screens. Passing baseline tests included demo bypass/deletion behavior and did not establish Phase 9 safety. The implementation validation below supersedes this baseline.
- References: [PayPeriodController](../../app/Http/Controllers/Admin/PayPeriodController.php), [deduction schedule selection](../../app/Models/Pas/EmployeeDeduction.php), [GeneratePayrollRunAction](../../app/Actions/Payroll/GeneratePayrollRunAction.php), [PayrollRunPolicy](../../app/Policies/Pas/PayrollRunPolicy.php), [PayslipDocument](../../app/Services/Documents/PayslipDocument.php), [BuildBulkPayslipsZipAction](../../app/Actions/Payroll/BuildBulkPayslipsZipAction.php).

### Phase 9 implementation record

Implemented, activated and validated locally on 25 November 2026:

- Administrators can edit earning-period dates and the optional approval cutoff with a required reason. Calendar months/halves and non-overlap across both frequencies apply to new/edited earning windows. Cutoff-only edits preserve unchanged legacy windows. Code and frequency remain fixed in the editor.
- Organisation → period → run locks enforce tenant boundaries and inspect every shared run. Computing, pending-approval, approved, posted and voided runs block edits and deletion, including for platform administrators. Reopening a period does not bypass these checks.
- Eligible recalculations retain run IDs, refresh the active employee cohort and current inputs, and select policies/rates by revised period end. Period revisions and calculation UUIDs reject stale requests, jobs and callbacks. Preparation errors roll back the edit; dispatch/computation failures remain non-postable with retry controls.
- Obsolete totals, payslips and ZIP pointers are invalidated. Draft documents use their calculation's date snapshot; PDF generation and ZIP publication check current revisions and completeness. Issued archives and processing history remain protected. Missing revisions in older queued callbacks fail closed.
- The interface exposes submit → administrator approval → post, affected-run warnings, progress and retry. Generation also rejects a period selection that changed after the form loaded. Direct posting of computed payroll is removed.

Validation and activation:

- **Backend:** 2,387 passed, 10 skipped, 10,825 assertions across Unit, Feature and Architecture suites, using explicit SQLite in-memory databases. Coverage includes shared periods, roles/tenants, protected states, stale jobs/requests/documents, failure/retry, effective dates and simulated interleavings. These tests do not replace concurrent MySQL acceptance.
- **Frontend:** 543 tests passed across 58 files. TypeScript, ESLint, Prettier, PHPStan, Pint and the production build passed.
- Applied only the additive `2026_11_25_110349_add_payroll_period_revisions` migration locally. Before/after comparisons across 22 tables preserved all 542 existing rows, including five computed and six posted payroll runs. No reset, rollback or existing LMS write occurred.
- Live checks confirmed protected-date controls, the unused-period editor, computed/posted action visibility and a usable 390px mobile dialog. No live payroll dates or transitions were saved during inspection.
- Local background processing was subsequently activated for the requested AED demonstration: `QUEUE_CONNECTION=redis`, configuration cache cleared, and Horizon running. For rollout, drain existing work and restart workers with the updated code; obsolete payloads intentionally cannot finalize results. HR/Finance acceptance and isolated MySQL concurrency/performance validation remain open.

### AED demo organisation

Created locally on 25 November 2026 after the user requested another currency and selected separate sample employees:

- **AED Demo School** (`aed-demo`, school ID 3), with fixed AED currency and currency-code display. Saving the sample salaries activated the permanent currency lock.
- Its own synthetic staff database, `payroll_demo_aed_lms`, uses a dedicated SELECT-only connection. It contains three fictional employees; no existing school's staff records were copied. The existing platform administrator can select the school using the tenant switcher.
- Monthly salaries: Demo Teacher One **AED 12,000.00**; Demo Finance Officer **AED 8,500.50**; Demo Support Staff **AED 6,000.00**. Total **AED 26,500.50**. Read-only calculation previews returned these exact amounts.
- An explicitly documented demo policy disables SSS, PhilHealth, Pag-IBIG and BIR withholding from 1 January 2026. This demonstrates organisation-level switches; it is not a production UAE statutory configuration.
- Period **DEMO-2026-11**, 1–30 November 2026, remains open. On the user's subsequent instruction, generated **payroll run #14** through the application using the Redis/Horizon worker. All three employee jobs completed with zero pending/failed jobs; the run is **computed**, has three payslips, a current calculation revision and no calculation error.
- Saved gross/net pay totals **AED 26,500.50**, with **AED 0.00** employee deductions and employer contributions under the demo policy. Submission, approval and posting timestamps remain empty so the user can review the results. No accounting posting was created.
- Live employee and generation screens show only the three sample staff and AED amounts. Another school's payroll URL returns 404 while this tenant is selected. All 542 pre-existing records remained unchanged after provisioning and inspection.

## Work packages

### W0 Validate existing features

Local tests and UI inspection are recorded above. Complete the client demonstration of logo changes, contact/supplier import, existing recurrence, employee exemptions, and invoice email using agreed test records and an authorised test inbox. Compare the deployed version and verify storage, scheduler, queue workers, and mail operation before classifying a missing feature as new development.

Accept when the client can complete each existing flow with the intended role and organisation. Test import errors and duplicates, queued payslip logos, invoice attachments and recipient overrides, recurrence duplicate prevention, and tenant isolation. Record confirmed gaps separately; do not rebuild working features.

### W1 Display readable salary amounts in Excel

Dependencies: D3 and the currency contract from D1.

Update `EmployeeBulkEditExport` and `EmployeeBulkEditImport` together. Introduce an unambiguous major-unit salary heading, numeric Excel formatting that hides unnecessary trailing zeros, and explicit template currency/version metadata. Preserve integer minor-unit storage and exact decimal parsing. Validate that a template belongs to the intended currency before applying it.

Acceptance: export and reimport preserve `59,000`, `59,000.50`, zero, and large valid salaries exactly. Invalid precision, ambiguous headers, and unsupported input formats produce row-level errors. Legacy minor-unit templates remain supported through explicit schema detection. A formatting change must never reduce a stored salary by a factor of 100.

### W2 Extend recurring invoice schedules

Dependencies: D5; coordinate timezone preferences with W3 if selected.

Extend `RecurringInvoice`, invoice/schedule requests, forms, and `GenerateDueInvoices`. Implement semiannual support, then custom every N months as a separate increment. Retain the original date anchor and existing claims that prevent billing twice. Weekly and arbitrary-date schedules are outside the selected scope.

Acceptance: January 31, leap years, six-month and custom month intervals, end dates, pause/resume, missed runs, retries, and concurrent generation behave as agreed. Existing schedules keep their dates and consumed periods. Changing cadence must not recreate already billed periods. Generation creates drafts for manual approval.

### W3 Establish currency and document display settings

Dependencies: D1 and D9. This is the largest cross-cutting package.

Extend organisation settings with base currency and the agreed locale/display preferences. Keep currency identity separate from symbol/code/hidden display choices. Inventory money handling across employee inputs, payroll results, invoices, recurring templates, payments, journals, opening records, reports, PDFs, exports, email, and payment gateways.

Implement D9's issued-document preservation here: retain immutable issued artifacts or sufficient branding, template, and display snapshots to reproduce them. Keep referenced logo assets after replacement/removal. New/draft documents use current settings. Download and resend must identify the issued version; historical records lacking an original artifact must not be presented as exact originals without evidence. Define document-specific issuance boundaries before coding this increment.

Preserve integer minor units; make currency explicit in money boundaries and persisted financial snapshots. Backfill existing records as PHP without converting their values. Reuse central formatters for screens and documents, replacing fixed peso strings. Snapshot the currency when financial records are created and enforce agreement across linked records. Verify each payment provider's supported currency path before enabling it; refuse unsupported combinations clearly.

Acceptance: identical stored amounts retain their value and currency through calculations, posting, export, PDF, and email. PHP/AED/USD examples display consistently. Currency changes are blocked after transactions begin. Settings changes cannot relabel historical amounts, combine currencies in a total, or alter issued appearance. Test logo replacement/removal and re-download/resend against archived originals. Mixed currencies within an organisation and exchange-rate conversion are outside scope.

### W4 Configure organisation contribution policies

Dependencies: D2's clarified enable/disable scope, D9, and W3. Deliver the requested controls for Philippine and UAE organisations together.

Add organisation-scoped, effective-dated enable/disable settings around `StatutoryContributionRegistry` and the payroll computation service. Initially expose the existing SSS, PhilHealth, Pag-IBIG and BIR withholding contributions; existing configured contribution codes use the same mechanism. Keep existing Philippine settings enabled during migration. Organisation administrators explicitly choose applicability; currency selection does not toggle deductions automatically. Disabling one school's contribution must not void a catalog row used by other schools. An organisation-disabled contribution is omitted for all its employees; existing individual exemptions still apply when the organisation enables it. Preserve the agreed distinction between non-applicability and employer-paid employee shares.

Record who changed a setting, why, its effective date, and the settings used by a payroll calculation. Previously finalized results retain their original settings; editable runs follow an explicit recalculation flow. Enabled rules must be currency-compatible: do not apply a PHP monetary threshold to an AED/USD salary. Missing configuration for an enabled contribution is an error; explicit disabling is a supported setting. These controls do not calculate new UAE statutory benefits or determine legal eligibility automatically.

Acceptance: toggling each contribution changes only the intended organisation's eligible calculations, including employee/employer shares and dependent withholding; another organisation and finalized runs remain unchanged. Employee exemptions, effective dates, explicit recalculation and audit records behave consistently. Validate PHP/AED/USD currency examples and selected on/off combinations for both launch organisations. Unaffected Philippine calculations reproduce existing results; the approved SSS correction has its own tracked remediation and reconciliation. Acceptance covers the requested controls, not certification of a complete UAE statutory payroll system.

### W5 Safely edit payroll periods and dates

Dependencies: D4 and D9, the Phase 8 currency/policy snapshots, and P9-1–P9-5 in the Phase 9 review above.

Extend `PayPeriodController`, validation, policy, and the period/run UI through a dedicated action for earning-period start/end and cutoff only. Do not add a payment-date field or alter actual execution timestamps. Inspect every run sharing a period before changing it, because editing one period can otherwise rewrite the date context of already finalized payroll.

Lock the organisation, period and affected runs during the transition; reject edits during computation or when any affected run is protected. Validate agreed calendar, cutoff and overlap rules. Invalidate computed totals and draft documents; reuse refactored generation steps to recalculate affected existing runs and block submission/posting until results are current. Guard calculation/PDF jobs and ZIP publication against obsolete period/calculation revisions. Prevent protected-run deletion from bypassing these history guarantees.

Acceptance: eligible edits update all affected draft results; forbidden edits leave every record unchanged. Test shared periods, stale jobs, posting races, contribution effective dates, and recalculation failures. Confirm the intended approval flow explicitly: the current model permits a demo path from computed directly to posted.

### W6 Configure document numbering

Dependencies: D6 and D9.

Replace fixed-prefix allocation behind `InvoiceNumberAllocator` with an organisation/type series service and settings UI. Keep draft-time allocation of internal references. Validate prefixes, width, next number, reset policy, and collisions with existing/imported references. Allocate atomically with database uniqueness enforcement, including simultaneous first use of a new series. Apply settings only to future documents and retain an audit trail.

Acceptance: concurrent requests cannot receive the same reference; organisations remain independent; resets and backdating follow the agreed rule; existing documents never change number. Test rollback, retry, and settings edits after use. Official issuance numbering is outside the selected scope.

### W7 Add customer credit notes

Dependencies: D7, W6 where applicable, and the W3 currency contract.

The [25 November implementation plan](customer-credit-notes-plan.md) uses an **Add Credit Note** action on the original invoice, with amount/reason entry and existing approval roles. It separates reusable features from new work and records pending decisions, including paid-invoice credits and optional email. The user accepted the recommendations and authorised implementation on 26 November 2026. The workflow is implemented, activated and validated locally. See the [26 November implementation record](customer-credit-notes-plan.md#implementation-and-validation--26-november-2026) for preservation, concurrency and demo evidence; organisation-specific Finance rollout acceptance remains pending.

This confirmed new workflow requires credit-note records, lines, approval, original-document linkage, allocation, and reversal behavior. Reuse posting actions and the accounting-period guard. Extend balance calculations and reports so an approved credit changes the correct customer's balance exactly once. Supplier credits and cash refunds are outside this release.

Acceptance: partial/full credits, limits against credited amounts, already-paid invoices, tax treatment from approved examples, locked periods, repeated approval, and void/reversal behavior produce the agreed balances and balanced journal entries. Issued records retain their history.

### W8 Issue and email payment acknowledgements

Dependencies: D7, D9, W3, and W6 for any allocated acknowledgement reference.

Build a payment acknowledgement from a posted `Payment`, including allocations and any unallocated advance. Add PDF preview/download and email. Reuse invoice mail conventions for organisation branding, validated recipient override, and background delivery; keep acknowledgement eligibility separate from invoice eligibility. Do not label this document an official receipt.

Track queued, sent, and failed delivery attempts and permit deliberate resend. Mail failures must not undo a posted payment. Define what a voided payment does to previously issued acknowledgements and downloadable links while retaining original artifacts. Default to manual sending unless automatic delivery is confirmed.

Acceptance: partial payments, payments across several invoices, advances, gateway fees, failed delivery, duplicate retries, and explicit resend produce correct documents without duplicate financial transactions. Acknowledgement value reflects the agreed gross payment; previously issued copies remain traceable after a void.

#### W8 review — 26 November 2026

Status: existing features reviewed; the user confirmed all five recommendations (PA1–PA5) on 26 November 2026. No acknowledgement implementation or database changes were made during this review. D7's payment-acknowledgement scope, D1 currency rules and D9 permissions/history remain confirmed.

| Existing foundation | New acknowledgement work |
| --- | --- |
| Customer receipts/supplier disbursements; draft, posted and voided states | Customer-receipt eligibility and acknowledgement actions on the payment detail page |
| Locked posting/voids, invoice allocations, partial payments and advances | One permanent acknowledgement per payment, with a consistent issue-time snapshot |
| Gross payment and processor fee accounting | Customer PDF with the gross amount, invoice allocations and advance separately |
| Tenant currency, branding, audit and existing accounting roles | Acknowledgement-specific policy checks, archived appearance and customer details |
| Credit-note immutable archives and tracked queued/sent/failed email | New document/archive type, template, delivery records and cancellation checks |
| Configurable internal numbering | Acknowledgement series; preserve existing payment/bank/gateway references |

Confirmed implementation decisions:

| ID | Accepted decision |
| --- | --- |
| PA1 Scope | Customer money received only, including manually recorded and supported online payments. Cover partial, multi-invoice and fully/partly unallocated advances. Defer supplier payment advice. |
| PA2 Creation and delivery | **Create acknowledgement** on a posted payment, then **Download PDF** / optional manual **Send by email**. One acknowledgement and internal `PA-2026-00001` reference per payment, using the actual issue year; repeat requests return the same document. No second financial approval. Use the existing staff roles and validated recipient override, tracked delivery and deliberate resend. |
| PA3 Contents | Show organisation/customer, acknowledgement reference, original payment date, actual issue date, currency, gross amount paid, payment method/reference, each invoice allocation and any unallocated advance. Exclude processor fees/net settlement, internal accounts/notes and changing invoice balances. A customer payment of 1,000 with a 30 processor fee is acknowledged as 1,000. |
| PA4 Voids | Retain original bytes/history; subsequent normal downloads clearly show VOID. Cancel pending sends and block new normal emails after payment voiding. No automatic cancellation email. |
| PA5 Existing payments | Allow existing posted customer payments when their stored payment/allocation/posting evidence reconciles. First issue uses current available customer/branding details with the actual new issue date; never claim those details existed on the original payment date. Preserve existing amounts, references and documents. |

Implementation boundaries:

- Creating/downloading/sending this document must not post another journal, settle an invoice again, apply an advance, recalculate tax, change a payment or require reopening its closed historical accounting period.
- Snapshot from the payment's gross amount and saved allocations, not current invoice balances. Reconcile evidence and reject missing/inconsistent or cross-organisation/currency links rather than invent historical details. Preserve the first issued appearance through later contact, logo and currency-display changes.
- Serialise first issue, cancellation and delivery checks with the existing organisation-first lock order and current database reads. Allocate the reference and archive atomically. PDF failure leaves the financial payment posted and document creation retryable; mail failure does not undo either payment or issued archive. An external mail service cannot retract an already handed-off message.
- Gateway callbacks already create posted payments from verified events; the browser's return page alone is not eligibility. Existing gateways are PHP-only; AED/USD manual receipts remain within the acknowledgement recommendation. No gateway expansion is included.
- Posted advances can be documented today, but applying them to later invoices is not currently available through the posted-payment editing flow; acknowledgement work does not add that separate financial feature.
- Reuse the current payment screen and invoice-to-payment navigation. Keep staff create/send and auditor view/download abilities distinct; do not add a role or duplicate payment approval.

Validation completed for the existing foundations: 101 focused backend tests / 411 assertions (payment posting, allocations, endpoints, archives and credit-email handling) and 26 payment-form frontend tests passed. New acceptance coverage must include duplicate first issue/number allocation, PHP/AED display, partial/multi-invoice/advance examples, gateway gross-versus-fee amounts, tenant/role isolation, source evidence, unchanged payment/invoice history, snapshot stability, closed-period historical payments, issue-versus-void/send races, PDF failures and deliberate email retries/resends. Actual delivery and organisation-specific appearance require a designated test recipient/sample during acceptance.

#### W8 implementation and validation — 29 November 2026

Status: PA1–PA5 implemented and activated locally. The payment detail page now offers **Create acknowledgement**, then **Download PDF** and optional **Send by email** with a prefilled, editable recipient. One immutable acknowledgement is issued per payment; numbering is configurable per organisation without replacing bank/payment references or changing existing numbers. No additional financial approval or posting is created.

- Acknowledgements store encrypted issue-time customer/branding, currency, original payment date, gross amount, allocations and advance snapshots. Existing posted receipts qualify when their original journal/allocation evidence reconciles, including closed historical periods. Supplier payments, draft/voided sources and inconsistent/cross-tenant evidence cannot create new documents.
- First issue, numbering and PDF archival commit together; PDF failure leaves the original payment unchanged and creation retryable. Saved PDFs exclude processor fees, internal accounts/notes and current invoice balances. Missing originals fail closed rather than being reconstructed.
- Manual email requests are saved and dispatched after commit. Repeat requests reuse the same delivery; a deliberate resend uses a new request. Workers claim each attempt once, recheck the current payment and retain delivery history. Uncertain transport outcomes ask staff to check with the recipient before another attempt. Payment voids preserve the issued original, produce clearly marked VOID downloads, cancel queued attempts and block new sends.
- Tenant-scoped routes, policies, current locking reads and worker checks protect creation, download and delivery. Auditors can download but cannot create or send. A stale staff screen receives an explanatory error if the payment changes before submission.

Validation: 2,538 Unit/Feature/Architecture tests passed, with 10 existing skips; all 10 browser tests passed after installing the matching locked Playwright browser runtime in a temporary directory. All 585 frontend tests passed, with 14 acknowledgement tests rerun after the final delivery-message correction. PHPStan, Pint, TypeScript, lint, formatting, production build and diff checks passed. Four isolated MySQL overlap scenarios passed with pre-lock read snapshots: shared first numbering, duplicate first issue, void-before-issue and issue-before-void. The temporary database was removed and its absence verified; existing payroll/LMS databases were not used for those races.

Local activation applied only `2026_11_28_231444_create_pas_payment_acknowledgements_table` and `2026_11_28_231516_create_pas_payment_acknowledgement_deliveries_table`. Fingerprints confirmed all 677 original rows across 22 payroll/accounting tables unchanged. A separate fictional AED invoice 28 and payment 21 demonstrate 1,200 received, 1,000 applied and 200 advance; acknowledgement 1 is `PA-2026-00001`. Browser creation and PDF download left that payment, allocations, invoice and journal unchanged. Desktop/mobile screens and the email dialog were inspected, with no JavaScript errors or page overflow. The local queue worker is running with no failed jobs.

Remaining rollout acceptance: Finance approves organisation-specific appearance and a designated recipient verifies actual email delivery. No real email was sent. Full statements remain W9 work; these checks do not complete Gate 10 or unrelated Phase 5 reports. Demo screenshots and PDF are saved locally under `storage/app/private/payment-ack-demo/`.

### W9 Export customer and supplier statements

Dependencies: D8, D9, and the W3 currency/history contract. Credit integration depends on W7; invoice/payment statement queries can be developed earlier, but final acceptance includes customer credits.

Add a statement service, authorised report page, and shared PDF/Excel data model. Build opening balance, dated activity, running balance, and closing balance from the agreed source documents, posted payments, allocations, advances, and credits. Separate customer and supplier balances for contacts with both roles.

Use business dates and defined cutoff boundaries, including later-entered backdated activity when regenerating a statement. Preserve each issued copy separately with its generation time and reporting range; regeneration must not overwrite it. Current `amount_paid_centavos` values represent today's balances; they cannot reconstruct a historical statement after later payments. Design historical queries and, where necessary, event history for allocations, voids, and reversals according to D8. Reconcile contact opening items against ledger opening balances without counting both or inventing contact ownership for an unallocated control-account balance.

Acceptance: client-approved customer/supplier examples reconcile across screen, PDF, Excel, and the relevant accounts. Cover activity before/inside/after the range, partial payments, later allocations/voids, backdated entries, opening items, advances, customer credits, and date boundaries. Verify archived copies remain unchanged after later postings or branding changes. Exporting must not modify financial records or expose another organisation's contacts.

#### W9 review — 29 November 2026

Status: existing features reviewed and focused regressions validated. No statement implementation, migrations or business-data changes were made during this review. The Word document requests **“Option to Export Statement of Account (SOA) of Clients/Suppliers.”** D8's PDF/Excel formats, opening/activity/closing balances, advances/credits, separate receivable/payable statements, business-date recalculation and preserved issued copies are already confirmed. The detailed workflow below is a recommendation, not additional wording from the document.

| Existing foundation | Statement work still required |
| --- | --- |
| Customers/suppliers, including contacts with both roles; invoices/bills, receipts/disbursements and saved allocations | Contact-level customer and supplier statement queries, page and entry points |
| General ledger opening/running/closing balances and current receivables dashboard | Historical balances from dated source activity, independent of today's paid/credited totals and status |
| Dated customer credit approval, application, reversal and void history; posted cash advances | Correct credit/advance presentation without double-counting applications or automatically settling invoices |
| Imported unpaid invoices/bills and opening-item reconciliation | Verified cutover handling, missing-history detection and statement-specific reconciliation |
| PDF/Excel exporters, tenant currency/display rules and existing accounting roles | Matching statement formats, contact/date filters and scoped statement permissions |
| Immutable, encrypted and integrity-checked PDF archives | Statement issue/version records and preserved PDF **and Excel** artifacts for each saved copy |

Historical calculation boundaries:

- Include original posted activity and its business-dated reversal separately, even when the source is voided today. Use reversing journal dates for ordinary invoices/payments; `voided_at` records execution time, not necessarily the effective date. For example, a November invoice paid in December remains outstanding on a November statement.
- Credit approval affects the contact balance once. Later credit applications/reversals change which invoices are covered, rather than issuing another credit. Payment allocations currently become fixed at posting; their business date follows the payment. Applying previously posted advances later is a separate financial workflow.
- Opening items retain only the amount still due at cutover. Verified importer rows preserve that cutover in `approved_at`/`sent_at`; their original invoice date must not imply that pre-cutover transactions are available. The current school opening date may change after reversal/replacement, and there is no durable link from an item to its opening-journal version.
- Opening-item cancellation can lack an effective business date because there is no original journal to reverse. Some existing paths also permit payments or reversals before their source dates. Detect missing or contradictory evidence; do not invent dates or silently rewrite historical records.
- Manual journal lines and aggregate opening advances do not identify a contact. Reconciliation must report unattributed differences internally, never distribute them by guessing from names, account descriptions or current account overrides. Only statements affected by incomplete evidence should be blocked under the recommended rule; unrelated contacts/ranges should remain usable.

Remaining decisions, asked on 29 November 2026:

| ID | Recommendation | Status |
| --- | --- | --- |
| ST1 Balance presentation | Show unpaid invoices/bills, unapplied customer credits and customer/supplier advances separately, with a clearly labelled informational net position within that statement side. Example: 1,000 unpaid and 200 advance gives an 800 net position; the invoice remains unpaid until an authorised application occurs. Never net customer and supplier sides. | **Confirmed, 29 November 2026:** separate figures plus informational net position. |
| ST2 Issue workflow | **Preview → Save statement → Download PDF/Excel**. Staff save one immutable reference/version with both artifacts and issue-time branding/contact data; new generation makes a new copy. No second financial approval. Auditors preview and download saved copies. | **Confirmed:** explicit Save statement; freeze both formats together. |
| ST3 Incomplete history | Permit an internal preview explaining the missing evidence, but block issuing/exporting an affected statement until reliable cancellation/opening history is resolved. Complete statements can proceed. Resolution must be separately evidenced and audited, not a guessed backfill. | **Confirmed:** block affected issued copies until evidence is resolved. |
| ST4 Legacy credits/advances | Establish whether balances carried from before the system must include per-contact credits or advances. Current opening import covers unpaid invoices/bills only; supporting these other opening balances requires a separate scoped import. | **Confirmed:** use existing opening invoices/bills for now; flag other legacy balances. No new opening credit/advance import. |

Proposed implementation order after those decisions: (1) historical event queries, reconciliation and evidence safeguards; (2) one Statements report with customer/supplier/contact/date filters and contact-row shortcuts; (3) matching PDF/Excel outputs and immutable issued-copy history; (4) regression, concurrency, preservation and fictional PHP/AED examples. Keep single-contact generation/manual download as the initial flow. Statement emailing, scheduled/bulk generation, supplier credit notes and a new advance-application workflow are not implied by the export request.

Validation: **137 existing tests passed / 468 assertions** using PHP 8.4, SQLite `:memory:`, array mail/cache and synchronous queues. Suites: `LedgerReportServiceTest`, `ReceivablesServiceTest`, `OpeningItemTest`, `InvoiceBalanceTest`, `PaymentPostingServiceTest`, `CreditNoteWorkflowTest`, and `CreditNoteIntegrationSafetyTest`. These prove the source foundations, not completed statements. New coverage must prove as-of balances around later payments/reversals and backdating, dual-role contacts, suppliers/advances/credits, cutover evidence, exact screen/PDF/Excel agreement, tenant/role restrictions, immutable versions and consistent generation during concurrent postings. Client sample acceptance remains pending.

#### W9 implementation and validation — 29 November 2026

Implemented the agreed **Reports → Statements → Preview → Save statement → Download PDF/Excel** flow, with customer/supplier shortcuts on contacts. Existing accounting staff save statements; auditors preview and download issued copies. A permanent configurable `SOA` reference, reporting range, actual issue time, contact details, branding and currency are saved with both encrypted, integrity-checked artifacts in one transaction. Retries return the same issued copy; deliberate regeneration creates another version. Missing/corrupt archives fail closed rather than being reconstructed from current data.

Historical balances use original postings and business-dated reversals. Customer credits reduce the net position once; their allocation/reversal only moves amounts between unpaid and unused-credit balances. Cash advances stay separate. Original payment control postings reconcile with saved allocations and advances, independent of current contact account settings. Customer and supplier sides never offset each other. Inactive contacts remain available for historical reporting.

Existing imported unpaid invoices/bills are supported at their verified opening cutoff. Future imports retain the original opening journal/date, and future cancellations retain an immutable business date. Existing rows receive no guessed backfill. Unattributed opening/manual control balances are warnings, not invented contact allocations. Missing or inconsistent source history blocks affected issuance while preserving internal previews. Opening-item cancellations without an attributable ledger correction cannot produce an issued statement at or after the affected cancellation date. Legacy credits/advances need separately approved evidence/import work; no new import or advance-application feature was added.

Validation: **2,598 Unit/Feature/Architecture tests passed**, with 10 existing skips, plus **10 browser tests** and **597 frontend tests**. PHPStan, Pint, lint, formatting, TypeScript, production build and diff checks passed. Five isolated MySQL concurrency scenarios passed: posting-before-save, save-before-posting, duplicate save, separate issued versions, and payment reversal-before-save, including pre-lock repeatable-read snapshots. The temporary database was removed and its absence verified. Actual browser checks confirmed the stale-preview error survives a refreshed form, mobile layouts fit, and another organisation receives 404 for issued screens and both downloads.

Local activation applied only the three statement migrations: `2026_11_28_235535` (nullable source-history fields), `235641` (statements) and `235642` (archives). All **692 pre-existing rows across 24 payroll/accounting tables** retained identical original values after activation and demo generation. AED Demo School now has three issued examples: `SOA-2026-00001` shows 800 due after a 200 customer credit; `00002` shows a 200 customer advance and −200 net position; `00003` shows 400 due from a new fictional 600 supplier bill less 200 paid. Screen, PDF and Excel agree; repeated downloads return identical bytes. Demo artifacts are under `storage/app/private/contact-statement-demo/`.

Remaining acceptance: Finance reviews organisation-specific appearance and reconciled customer/supplier opening examples. No statement email, bulk/scheduled generation, supplier credits, refund workflow or production deployment is included. Gate 10 and integrated rollout remain open.

## Phase 11 review and validation — 29 November 2026

**Verdict: local functional validation passes after the fixes below; production rollout is not ready.** Re-read the original Word document and reconciled its five payroll and six accounting requests with current source, tests and screens. The updated request table above distinguishes implemented behavior from outstanding acceptance. No additional feature requirement was inferred from the attachment. The detailed currency, dates, credit, acknowledgement and statement behavior follows the user's recorded decisions.

### Defects reproduced and corrected

| Area | Evidence before the fix | Result |
| --- | --- | --- |
| Contact import | A preview from one school could be confirmed after switching schools, including cached account references. | Preview is bound to its school, cleared on mismatch, and account ownership/type is revalidated under locks. |
| Invoice email | A stale invoice instance could overwrite a later void/paid status as `sent`, or repeat an unattended send. | Reload and claim under organisation/invoice locks, preserve current state, then hand off mail after commit. Seven initial import/email regression cases failed before changes; the expanded focused suite passes 62 tests/198 assertions. |
| Payroll periods | A transaction waiting on the school lock could use an older snapshot and accept an overlapping period. | Current locking overlap lookup rejects the second period. |
| Payroll generation | A waiting transaction could miss another run becoming pending approval. | Current locking lookup rejects generation against the protected state. |
| Recurrence | A waiting edit could miss a newly consumed period; generation could use old template lines or an old claim count. | Current reads protect cadence and use the latest template and consumed-period history. All five concurrency defects were reproduced on isolated MySQL before being fixed. |
| Mobile and terminology | Credit-note amount cards extended beyond a 390px screen; AED screens referred to BIR-specific document rules. | Amounts remain visible and tables scroll inside their cards; organisation/invoice wording is country-neutral. |
| CI setup | A clean source copy could not resolve ignored generated route bindings; the backend job did not install browser prerequisites. | Workflow installs the relevant PHP/Node dependencies, builds/generates routes before checks, and installs Chromium. Synthetic LMS data is still required for the backend job. |

### Verification completed

- Final PHP run: **2,620 passed, 10 existing skips, 12,335 assertions**, including the browser suite. Final frontend run: **597 passed across 63 files**. PHPStan reports zero errors; Pint, ESLint, Prettier, TypeScript, production build and whitespace checks pass.
- A temporary copy of all nonignored source files included the outstanding local changes but excluded `.env`, dependencies, generated routes and build assets. Fresh `composer install` and `npm ci` succeeded against the existing lockfiles. Build/route generation and all frontend checks/tests passed. The first offline install lacked cached packages; the network-enabled locked install succeeded. No dependency versions or lockfiles changed in this review.
- Nine real MySQL concurrency cases passed with pre-lock repeatable-read snapshots: overlapping periods, date edit versus submit in both directions, generate versus submit, first monetary data versus currency change, duplicate recurrence generation, cadence edit versus generation, changed template versus generation, and catch-up after a concurrent period claim. Each harness run created its own guarded schema, prohibited LMS access, and dropped/verified that schema afterwards. Payroll races used an empty synthetic cohort; these checks do not prove production-sized throughput and are not part of default SQLite CI.
- Read-only desktop/mobile walkthroughs covered PHP and AED organisation settings, salary imports, recurrence controls, payroll date restrictions, bulk contacts, invoices, credits, acknowledgements and statements. Eight foreign-organisation document requests returned 404; existing PDF/Excel downloads succeeded; no browser errors were observed. The live walkthrough used a platform administrator, so client walkthroughs with actual operational roles remain required.
- Local schema has no pending migrations; failed-job count is zero. The existing 692-row preservation baseline across 24 tables is retained. No live financial records, contribution rates, payroll statuses or schedules were changed by this review. No real emails were sent.

### Remaining release gates

| Gate | Evidence and next action | Owner |
| --- | --- | --- |
| Dependency security | `composer audit --locked` reports 120 advisory entries across 20 packages; npm reports 35 affected packages, including inherited and development-tool findings. These are package findings, not proof of an application exploit. Prepare and approve a constrained security update, prioritising the framework, spreadsheet/PDF and HTTP/mail stack; review changed locks and repeat audits, import/export, authentication, mail and payroll tests. | Dev + release owner |
| Hosted CI isolation | With a disposable key and deliberately absent LMS, the LMS guardrail suite passes 2 tests and errors on 17 read-dependent cases. Existing tests require staff/users/departments/designations/roles/student/guardian data; no shared complete synthetic fixture currently exists. Add test-only fixtures or a prepared synthetic service, retain all guardrails, and obtain an actual hosted CI run for the reviewed commit. Never use a real school dump. | Dev |
| SSS remediation | The review-only command still identifies original rate row 2. Posted runs 6, 9, 10, 11, 12 and 13 in organisation 1 remain preserved. Review and separately authorize applying the repair; Finance determines any historical adjustment. Do not rewrite posted payroll. | Platform administrator + Finance |
| Business acceptance | Approve PHP/AED currency and deduction selections, representative salary/contact workbooks, payroll dates/recalculation, recurrence and numbering, credit calculations, logo/display samples, acknowledgements and reconciled opening statements. The fictional AED deduction policy is not a production payroll approval. | Named HR/Finance approvers |
| Mail and public URLs | Local SMTP uses a test service and placeholder sender; configured application URL is HTTP. Supply an authorised test inbox, verified sender and target HTTPS URL; check public logo links, editable recipients, attachments, failure/retry and payment links in the target environment. | Deployment + Finance |
| Workers and schedules | Redis is configured, but Horizon was inactive at this review's status check. A prior successful local demo is not a managed-worker uptime check. Verify supervised Horizon, drain/restart behavior and scheduled execution. Recurring generation is configured at 19:00 UTC and resolves business dates in Manila; listing that schedule does not prove cron ran. | Deployment |
| Migration, backup and load rehearsal | Earlier local preservation and migration tests remain valid, but a restored target backup, encrypted-archive recovery and production-sized payroll/ZIP timings have not been demonstrated here. Verify them on nonproduction data without importing the reference SQL dump. | Deployment + Dev |
| Original launch prerequisites | Intended-role UAT, accessibility/cross-browser acceptance, reviewed HR/admin guidance, production smoke checks, a rollout owner/window and post-release monitoring remain open under Phases 4/5/11. | Client + Dev |

The framework's [TokenGuard advisory](https://github.com/laravel/framework/security/advisories/GHSA-f9x3-7vq9-cph6) and the [PhpSpreadsheet wrapper-bypass advisory](https://github.com/PHPOffice/PhpSpreadsheet/security/advisories/GHSA-87m4-826x-3crx) include versions in the current lockfile. This application currently configures a session-based `web` guard rather than TokenGuard, and the spreadsheet advisory describes different impact on PHP 8; do not claim an observed authentication bypass or remote code execution. Other findings remain to be triaged and resolved before release. Dependency changes require the repository's existing approval boundary; none were applied as part of this review.

### Proposed rollout order

1. Approve and validate dependency remediation, add isolated CI LMS fixtures, prepare a reviewed release commit including the previously untracked implementation files, and run hosted CI. A local dirty checkout is not a deployable release reference.
2. Confirm the target environment, named HR/Finance approvers, tenant settings and authorised test inbox. Complete the outstanding samples and the separately reviewed SSS action.
3. Restore and validate a nonproduction backup. Retain the existing encryption key and document storage: generating a new key would make encrypted records and archives unreadable. Rehearse the additive migrations and reconcile tenant ownership, counts, integer amounts, references, payroll states and archived-byte hashes.
4. Validate HTTPS, storage, supervised workers, cron, real test delivery, operational roles and representative payroll/export load. Use a documented maintenance window or compatible release order and drain/restart workers for the changed job payloads.
5. Obtain explicit rollout authorization, enable per organisation, perform smoke checks and monitor failed jobs, mail, recurring generation, reference collisions and statement reconciliation. After new financial writes, prefer a compatible code rollback or corrective forward migration; do not drop new financial/history tables to undo a release.

Rollout target, named approvers and test email addresses were requested during this review and are not yet confirmed. Gate 11 remains open. Official receipts, supplier credits/refunds, new UAE statutory modules and new legacy credit/advance imports remain outside the selected Word-document release; unrelated unfinished Phase 5 reports do not become completed by this review.

## School access extension — 29 November 2026

Separately requested and approved after the Phase 11 review; this is an additional user request, not a requirement inferred from the Word attachment.

- Platform administrators assign or revoke school administrators in the selected school. School administrators assign or revoke payroll approvers in their own school. Users appear after their first payroll sign-in; LMS records remain read-only.
- Explicit grants and revocations take precedence over LMS role mapping on later logins. Other existing role capabilities remain unchanged. Revoking an explicit school-admin assignment must not be undone by a later LMS login.
- Payroll approvers review runs and approve eligible submissions. The new role does not grant payroll preparation, posting, voiding, accounting or school-settings access. Existing additional roles retain their capabilities.
- A user cannot approve a run they created, recalculated or submitted. The rule also applies to platform administrators. Existing audit evidence and the recorded submitter establish preparation; prior approvals and financial rows are not rewritten.
- All assignment changes are audited and bound to the school. A stale page from a different selected school must be rejected. Account matching at login must never transfer a user's identity or saved access between schools.

Implemented and validated locally. The additive assignment migration is applied; login identity collisions and employee-profile ownership now use school/LMS identity correctly. Former staff remain visible for revocation but cannot receive new grants. Current locking reads serialize grants, revocations, login synchronization and approval. Backend/browser validation: **2,669 passed, 10 existing skips, 12,605 assertions**; frontend: **609 passed across 65 files**. The additional local seeder-routing regression passed separately; PHPStan, Pint, TypeScript, ESLint, Prettier and production build pass.

The full regression run exposed a legacy `DemoPayrollSeeder` test that invoked `DemoUsersSeeder` against the connected local LMS and refreshed four existing `@demo.test` accounts. Both legacy seeders now refuse execution outside the shared in-memory testing mirror, demo payroll tests provide synthetic staff, and automatic local invocation was removed. Demo approval uses separate school-bound maker/approver identities. Other remaining LMS-dependent CI tests still need their own synthetic fixtures; this fix does not close the hosted-CI gate.

### Presentation data — 30 November 2026

The user confirmed a full PHP/AED payroll/accounting demonstration. The existing fictional AED school remains school 3, now available at `payroll-aed-demo.test`; separate PHP Demo School 4 uses `payroll-php-demo.test`. Each has three fictional payroll employees and four school logins (administrator, maker, approver and unassigned candidate). Credentials and the walkthrough are private, ignored files under `storage/app/private/presentation-demo/`; no credentials belong in source control.

December runs 15 (AED net 26,500.50) and 16 (PHP net 112,553.54) are pending independent approval. November run 14 remains unchanged. December accounting periods and mapped accounts are ready for an intentional posting demonstration; empty January earning periods support date-editing demonstrations. PHP amounts illustrate the existing shared contribution configuration, not production statutory sign-off.

PHP accounting examples reconcile a 20,000 invoice, 2,000 credit and 10,000 receipt to 8,000 receivable, plus a 6,000 supplier bill and 2,000 payment to 4,000 payable. Saved acknowledgements and PDF/Excel statements are available. Future semiannual/custom schedules retain draft approval. Existing AED credit/advance/statement examples are reused.

Nine browser logins, school/role restrictions, 12 accounting screens, 12 document downloads and two salary templates passed local walkthroughs. The setup checked 907 original rows across the captured payroll/accounting tables and preserved the platform identity; only the existing AED school's demo domain was intentionally configured. No payroll was approved/posted and no real email or money was sent during preparation. The local Horizon worker was started and confirmed running. This extension and local demo do not close the outstanding rollout gates above.

## Phase ownership and dependencies

These are the same phase numbers used in the main delivery plan. Complete task checkboxes there; record decision outcomes here. Phases 1–5 retain their original work and status. Customer statements, credit-note workflows, and receipt documents now have one delivery owner in Phase 10; the other outstanding Phase 5 reports remain there.

| Phase | Deliverables | Entry condition |
| --- | --- | --- |
| [6 Existing feature validation and scope decisions](../../rules/PLAN.md#phase-6--existing-feature-validation-and-scope-decisions) | W0 demonstrations, approved examples, and decision owners | Current source/deployment comparison; unresolved decisions block only affected packages |
| [7 Salary templates and recurring invoice extensions](../../rules/PLAN.md#phase-7--salary-templates-and-recurring-invoice-extensions) | W1 salary template; W2 semiannual recurrence, followed by agreed custom recurrence | D3 and D1 currency contract for W1; D5 for W2; applicable D9 permissions |
| [8 Organisation currency and contribution policies](../../rules/PLAN.md#phase-8--organisation-currency-and-contribution-policies) | W3 currency/display and issued-document preservation, then W4 organisation deduction controls | D1/D2/D9; accept the requested currency and deduction behavior for both launch organisations |
| [9 Safe payroll date editing](../../rules/PLAN.md#phase-9--safe-payroll-date-editing) | W5 with recalculation and shared-period protections | D4/D9; may proceed alongside Phase 8 against agreed snapshot interfaces |
| [10 Accounting documents and statements](../../rules/PLAN.md#phase-10--accounting-documents-and-statements) | W6 internal numbering; W7 customer credits; W8 payment acknowledgements/email; W9 statements and issued archives | D6/D7/D8/D9 and currency contract; W7/W8 consume W6 where numbered |
| [11 Integrated acceptance and rollout](../../rules/PLAN.md#phase-11--integrated-acceptance-and-rollout) | Regression, migration rehearsal, client acceptance, and organisation rollout | Selected packages accepted; applicable original launch prerequisites resolved |

Statement design can begin under the confirmed D8 rules without waiting for acknowledgement email. Internal increments can be tested separately, but the requested controls must serve Philippine and UAE organisations together. No delivery dates are committed while the selected features' decisions and acceptance samples remain open.

## Verification and rollout

- Follow the existing controller/request/service/action/repository structure, reuse shared UI components, and keep LMS access read-only. New domain data belongs in payroll-owned tables with organisation scoping.
- Use additive migrations and an explicit backfill that preserves all existing amounts, references, and PHP identity. Rehearse on a nonproduction copy and reconcile record counts, totals, and tenant ownership. Establish a compatible rollback or roll-forward plan before enabling writes; do not drop newly recorded financial data to roll back an application release.
- Add targeted Pest tests for business transitions, permissions, tenancy, money, concurrency, and historical dates; add Vitest coverage for changed forms and display behavior. Exercise locking/number allocation against the production database engine, since SQLite does not prove concurrent row-lock behavior.
- Run affected suites while implementing. Before release run `npm run build`, `composer ci:check`, and `npm test`; provision the browser-test dependencies and verify fresh-checkout route generation as part of CI readiness.
- Visually compare payslips, invoices, payment acknowledgements, and statements with the approved examples. Test issued-version preservation after settings changes. Verify queue/scheduler behavior and email attachments through an authorised test recipient before client acceptance.
- Enable per organisation after acceptance. Monitor generation failures, rejected imports, failed emails, duplicate references, and statement reconciliation. W0 items close after demonstrated acceptance; new packages close only after migration and regression checks pass.

## Implementation references

- Organisation/logo and bulk contacts: [OrganisationController](../../app/Http/Controllers/Admin/OrganisationController.php), [SchoolLogo](../../app/Services/SchoolLogo.php), [ContactImport](../../app/Imports/ContactImport.php).
- Salary spreadsheet boundary: [EmployeeBulkEditExport](../../app/Exports/EmployeeBulkEditExport.php), [EmployeeBulkEditImport](../../app/Imports/EmployeeBulkEditImport.php).
- Currency and policy: [School](../../app/Models/Pas/School.php), [Money](../../app/ValueObjects/Money.php), [format-money](../../resources/js/lib/format-money.ts), [StatutoryContributionRegistry](../../app/Services/Statutory/StatutoryContributionRegistry.php), [PayrollComputationService](../../app/Services/Payroll/PayrollComputationService.php).
- Payroll lifecycle: [PayPeriodController](../../app/Http/Controllers/Admin/PayPeriodController.php), [PayrollRun](../../app/Models/Pas/PayrollRun.php), [GeneratePayrollRunAction](../../app/Actions/Payroll/GeneratePayrollRunAction.php).
- Recurrence and numbering: [RecurringInvoice](../../app/Models/Pas/RecurringInvoice.php), [StartInvoiceSchedule](../../app/Actions/Accounting/StartInvoiceSchedule.php), [GenerateDueInvoices](../../app/Actions/Accounting/GenerateDueInvoices.php), [InvoiceNumberAllocator](../../app/Services/Accounting/InvoiceNumberAllocator.php).
- Email, payments, and balances: [SendInvoiceEmail](../../app/Actions/Accounting/SendInvoiceEmail.php), [PaymentController](../../app/Http/Controllers/Admin/Accounting/PaymentController.php), [InvoiceBalanceService](../../app/Services/Accounting/InvoiceBalanceService.php), [ReceivablesService](../../app/Services/Accounting/Reports/ReceivablesService.php), [OpeningItemReconciliationService](../../app/Services/Accounting/Reports/OpeningItemReconciliationService.php).
