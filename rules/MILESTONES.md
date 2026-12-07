# MILESTONES.md — Payroll & Accounting System

> Client-facing companion to `rules/PLAN.md`. PLAN.md is the engineering contract; this file is the high-level view of gates, deliverables, and status. If the two ever disagree, PLAN.md wins.

**Original v1 timeline:** 16 weeks across Phases 1–4. Phase 5 and the client-request Phases 6–11 have no committed dates. **Sign-off:** written approval at each applicable gate.

Status legend: ✅ Done · 🟡 In progress · ⬜ Pending

---

## Client Request Phases as of 25 November 2026

The eleven client requests are integrated into `PLAN.md` as Phases 6–11. Phase 6 is underway: 196 backend tests and 24 frontend tests passed, and existing screens were inspected locally. Scope decisions are recorded; approved samples, deployment checks, and client acceptance remain open. Phase 6 frontend tests used temporary dependencies; Phase 7 repaired the repository lockfile and verified a clean installation.

| Phase | Client-visible outcome | Status | Acceptance owner |
| --- | --- | --- | --- |
| 5 — Invoicing and Accounting | Existing accounting delivery; remaining reports and deployment prerequisites stay open | 🟡 In progress | Client Finance + Dev |
| 6 — Existing Feature Validation and Scope Decisions | Local checks passed; scope recorded; client/deployment acceptance remains | 🟡 In progress | Client product owner + HR/Finance + Dev |
| 7 — Salary Templates and Recurring Invoice Extensions | Readable Excel salaries with legacy support; semiannual/custom month schedules implemented locally | 🟡 Awaiting acceptance | Client HR/Finance + Dev |
| 8 — Organisation Currency and Contribution Policies | Currency settings, deduction switches and history safeguards active locally; client acceptance and separate SSS remediation pending | 🟡 Awaiting acceptance | Client HR/Finance + Dev |
| 9 — Safe Payroll Date Editing | Safe date editing, recalculation and required approval active and validated locally; isolated AED demo available | 🟡 Awaiting acceptance | Client HR/Finance + Dev |
| 10 — Accounting Documents and Statements | Numbering, credits, payment acknowledgements and customer/supplier statements activated and validated locally; Finance acceptance and acknowledgement test-inbox delivery pending | 🟡 In progress | Client Finance + Dev |
| 11 — Integrated Acceptance and Rollout | Local integrated review and tenant/history/concurrency fixes validated; dependency security updates, CI LMS fixtures, target checks and client acceptance still required | 🟡 In progress | Client + Dev |

Phase 6 may start while the outstanding Phase 4 launch work and Phase 5 reports continue. Each package needs its own decisions resolved; unrelated pending decisions do not block agreed work. Phase 9 may overlap Phase 8 once shared interfaces are agreed. Statements need not wait for receipt email. Final rollout still requires all applicable launch prerequisites.

Customer statements, credit notes, and payment acknowledgements are confirmed scope, tracked once in Phase 10 with references from Phase 5. Official receipts, supplier credits, and cash refunds are outside this release. Other unfinished accounting reports remain in Phase 5.

The [decision register](../docs/improvement/payroll-accounting-client-requests.md#decisions-required-before-coding) records one fixed currency per organisation, exact Excel salaries with legacy support, earning-period/cutoff edits for draft/computed runs with recalculation, semiannual/every-N-month recurrence, internal references, customer credits and payment acknowledgements, and business-date PDF/Excel statements with issued copies archived. Multi-tenancy remains; Phase 8 limits shared-rate editing to platform administrators and keeps organisation policies with organisation administrators. Other existing role boundaries remain. Issued documents preserve their appearance after settings change. A dedicated Payroll Approver role has not been selected.

**Phase 7 progress:** the lockfile is repaired and a clean Node 22 installation/build passes. Salary spreadsheets preserve exact amounts and reject mismatched currency/organisation metadata; recurring invoices now include semiannual and custom 1–120-month schedules. Used schedules retain fixed cadence to protect billing history. Client acceptance and isolated MySQL concurrency checks remain open; see the [implementation record](../docs/improvement/payroll-accounting-client-requests.md#phase-7-implementation-record).

**Phase 8 implementation:** currency selection/display, permanent locks, organisation deduction switches, policy snapshots, stale-job guards and issued document archives are active locally. All four migrations applied in batch 27 after repairing an index-name compatibility issue without dropping data. All 542 existing rows across 20 tables remained unchanged; both organisations retain locked PHP. The local walkthrough and 125 post-activation backend tests passed, alongside seven updated frontend tests, code checks and the production build. The SSS review identified six posted runs; neither their results nor the saved rate was changed. Client examples, performance/concurrency acceptance and the separate SSS repair/Finance reconciliation remain open. See the [implementation record](../docs/improvement/payroll-accounting-client-requests.md#phase-8-implementation-record).

**Phase 9 implementation:** all five recommendations are implemented and active locally: calendar dates, overlap checks, optional approval cutoff, refreshed inputs and mandatory submit/approve/post. Tenant/state checks, preserved run IDs, stale calculation/document rejection and protected deletion enforce the history boundaries. The additive migration preserved all 542 existing records. Validation passed: 2,387 backend tests (10 skipped), 543 frontend tests, code checks and production build. Client acceptance and isolated MySQL concurrency/performance checks remain. The local Redis queue and Horizon worker are now active. See the [implementation record](../docs/improvement/payroll-accounting-client-requests.md#phase-9-implementation-record).

**AED demonstration:** AED Demo School is available in the school switcher with three fictional employees, a separate SELECT-only staff source and monthly salaries totalling AED 26,500.50. Its explicit demo policy disables Philippine deductions. November payroll run #14 completed all three background jobs and is computed for review: net pay AED 26,500.50, zero deductions/contributions, no submission/approval/posting. All original records remain unchanged. See the [demo record](../docs/improvement/payroll-accounting-client-requests.md#aed-demo-organisation).

**Open prerequisites:** organisation deduction selections and representative payroll/document examples, named acceptance participants, and target-environment mail/scheduler checks. The [validation record](../docs/improvement/payroll-accounting-client-requests.md#phase-6-validation-record) distinguishes local evidence from those remaining gates. The requested controls must serve Philippine and UAE organisations together; a new UAE statutory engine is not required for this scope.

---

## Historical v1 Status as of 2026-05-07

The engineering scope through Gate 3 is complete. The team is inside Gate 4 (launch readiness): performance pinning has shipped; the remaining work is the accessibility pass, client UAT, cross-browser smoke, and the production cutover.

| Gate | Window | Status | Sign-off owner |
|---|---|---|---|
| 1 — Foundation & Employee Management | Weeks 1–4 | ✅ Done (client demo + 2 stragglers outstanding) | Client + Dev |
| 2 — Payroll Computation Engine | Weeks 5–8 | ✅ Done (client demo outstanding) | Client (HR/Finance) + Dev |
| 3 — Batch Processing & Documents | Weeks 9–12 | ✅ Done (client demo outstanding) | Client + Dev |
| 4 — Reports, Audit & Launch | Weeks 13–16 | 🟡 In progress | Client |

---

## Gate 1 — Foundation & Employee Management (End of Week 4)

**Outcome:** A deployable shell with authenticated users, the LMS bridge proven, and the Employee Management module working end to end.

**Client-visible deliverables**
- Authentication against the existing LMS user table; five roles seeded (super-admin, payroll-officer, HR, auditor, employee).
- Read-only LMS bridge — writes to any LMS table raise an exception (defense in depth).
- Employee directory with filters, search, and pagination.
- Employee profile page with inline editing of payroll-owned fields (no LMS writes).
- Audit log captures actor, before/after, IP, and user-agent on every employee-profile change.

**Status:** ✅ Done — outstanding items: Forge staging/production environments not yet provisioned (client infra dependency); 200 ms directory perf measurement still owed; formal client demo sign-off pending.

---

## Gate 2 — Payroll Computation Engine (End of Week 8)

**Outcome:** Compute one employee's payroll for one period, end to end, including all Philippine statutory contributions, deductions, loans, allowances, and adjustments — with a real-time gross-to-net preview.

**Client-visible deliverables**
- Effective-dated contribution tables for BIR, SSS, PhilHealth, and Pag-IBIG with a super-admin admin UI for new rate versions.
- Computation engine validated against 10 hand-computed reference cases to the centavo.
- Deductions, loans, allowances, and one-off adjustments framework, all surfaced on the employee profile.
- Real-time preview page: pick employee + period, see gross-to-net update in under 500 ms server compute (perf-pinned).
- Zero floating-point arithmetic in any payroll path (architecturally enforced).

**Status:** ✅ Done — all 6 acceptance criteria ticked in PLAN.md §5 Phase 2. Awaiting client demo sign-off.

---

## Gate 3 — Batch Processing & Documents (End of Week 12)

**Outcome:** Run payroll for the entire company in one operation, approve and lock the period, and produce payslips as PDFs in bulk. Bulk employee-data movement via Excel.

**Client-visible deliverables**
- Pay periods and payroll runs with explicit lifecycle (draft → computed → approved → posted → voided).
- Approval workflow with period locking — approved runs are immutable; corrections require voiding and re-running.
- Single payslip view (HTML) and download (PDF), screen and print parity verified.
- Bulk payslip PDF generation packaged as a downloadable zip per run.
- Excel import for employee data with row-level validation, preview-diff, and confirm-to-apply (nothing writes on partial failure).
- Email payslip distribution (queued, configurable per run).

**Status:** ✅ Done — all 6 acceptance criteria pinned by `Phase3AcceptanceTest`. Awaiting client demo sign-off.

---

## Gate 4 — Reports, Audit & Launch (End of Week 16)

**Outcome:** Reports module, audit log viewer, end-to-end polish, and production cutover.

**Client-visible deliverables**
- Three reports (payroll summary, employee history, audit log) exportable to Excel, CSV, and PDF.
- Audit log viewer with filters (actor, action, date, target) and a before/after diff drawer.
- WCAG AA accessibility verification on critical pages; cross-browser smoke (Chrome, Edge, Safari, Firefox).
- Client UAT against sanitized real data; performance audit and bug triage.
- HR/payroll user guide and admin runbook (rate-table updates, role management, restore from backup).
- Production deployment with documented cutover and a 1-week post-launch hypercare period.

**Status:** 🟡 In progress — performance pinning across W13/W14/W15 shipped; the accessibility pass, UAT, cross-browser smoke, and W16 cutover are ahead. 0 of 5 phase acceptance criteria ticked.

---

## Client Dependencies

Items the client owes the project. A slip of more than one week on any of these shifts the corresponding gate.

| Dependency | Needed by | Status |
|---|---|---|
| Read-only LMS DB credentials | Week 1 | ✅ Provided |
| Sample employee export (≥ 20 records) | Week 1 | ✅ Provided |
| Role matrix and approval workflow | Week 2 | ✅ Provided |
| Current statutory contribution tables (BIR, SSS, PhilHealth, Pag-IBIG) | Week 4 | ✅ Provided |
| Hand-computed reference payroll cases (10+) | Week 5 | ⬜ Pending — using internal reference set; client cases will replace |
| Standardized payslip format mockup | Week 9 | ✅ Provided |
| UAT participants and schedule | Week 13 | ⬜ Pending |
| Production environment access (Forge, DNS, SSL) | Week 14 | ⬜ Pending |
| Currency scope, salary template examples, and recurrence rules (D1/D3/D5) | Before affected Phase 7/8 packages | 🟡 Scope confirmed; approve samples and any UAE scheduling requirements |
| Organisation deduction examples and editable payroll dates/states (D2/D4) | Affected Phase 8/9 acceptance | 🟡 Dates/states confirmed; currency and deduction controls for both launch organisations; configured examples pending |
| Numbering, credit/acknowledgement samples, and statement examples (D6/D7/D8) | Before affected Phase 10 packages | 🟡 Scope/history rules confirmed; Finance examples pending |
| Permissions, sample organisation, test inbox, and acceptance participants (D9) | Phase 6 and before each affected package | 🟡 Roles and issued appearance confirmed; acceptance setup pending |

---

## Out of Scope for v1

Explicitly deferred — not failures, scope decisions. See `rules/PLAN.md` §2 (Non-Goals) and §11 (Accounting Side) for full rationale.

- General Ledger / journal entries — the **Accounting** half of "Payroll & Accounting" ships as a later phase of this same project, not v1.
- Government e-filing integrations (BIR EFPS, SSS R3, PhilHealth EPRS).
- Year-end tax annualization and BIR Form 2316 generation.
- Loan amortization scheduling, biometric time-and-attendance, multi-company payroll, and a native mobile app.

---

## Timeline at a Glance

```
Month 1  W1–W4   Foundation & Employee Management         [Gate 1] ✅
Month 2  W5–W8   Payroll Computation Engine               [Gate 2] ✅
Month 3  W9–W12  Batch Processing & Documents             [Gate 3] ✅
Month 4  W13–W16 Reports, Audit, Polish & Launch          [Gate 4] 🟡
Week 17          Hypercare (post-launch, outside the plan)

Later phases (no committed dates)
Phase 5          Invoicing and Accounting                         🟡
Phase 6          Existing Feature Validation and Scope Decisions  🟡
Phase 7          Salary Templates and Recurrence Extensions       🟡
Phase 8          Organisation Currency and Contribution Policies   🟡
Phase 9          Safe Payroll Date Editing                        🟡
Phase 10         Accounting Documents and Statements               🟡
Phase 11         Integrated Acceptance and Rollout                🟡
```

---

## Where to Dig Deeper

- `rules/PLAN.md` — original v1 plan, accounting slices, and Phases 6–11 with task checkboxes, dependencies, and acceptance gates.
- [Client request specification](../docs/improvement/payroll-accounting-client-requests.md) — request mapping, decision register D1–D9, and implementation details W0–W9.
- `rules/CODING_STANDARDS_LARAVEL.md` and `rules/CODING_STANDARDS_REACT.md` — implementation conventions.
- `rules/THEME.md` and `rules/RULES.md` — visual design and UI implementation rules.
