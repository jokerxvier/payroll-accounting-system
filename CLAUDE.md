# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Payroll system built on the Laravel React Starter Kit. Uses Laravel 13 + Inertia.js v3 + React 19 + TypeScript. Authentication is handled by Laravel Fortify (login, registration, 2FA, email verification, password reset). Authorization uses Spatie Permission, with baseline payroll roles mapped from the LMS via `config/payroll.php` and explicit school-admin/approver grants or revocations retained in `pas_school_role_assignments` across logins. Served locally by Laravel Herd at `payroll-system.test`. Note the toolchain split: the local runtime and CI (`.github/workflows/ci.yml`) both run PHP 8.4, but `composer.json` pins `config.platform.php` to 8.3.27, so Composer resolves dependencies as if on 8.3 — a package requiring 8.4 will refuse to install until that pin moves.

Current phase: **Phases 6–11 — client-requested extensions and integrated acceptance** (`rules/PLAN.md` §5, after Slice 13). Phases 1–5 code is in place: payroll engine, batch processing, reports/audit, multi-tenancy, and the Phase 5 accounting module (ledger, journal, payroll→GL, contacts, invoices/bills, payments, ledger reports, Balance Sheet + Income Statement, opening balances, online payments, recurring invoices). Phases 7–10 are implemented and validated locally: salary templates, organisation currency and contribution policies (`Currency`, `OrganisationContributionPolicy`), safe payroll date editing, configurable document numbering, customer credit notes, payment acknowledgements, and customer/supplier statements. Phase 6 (validation of existing features) and Phase 11 (acceptance and rollout) are in progress. What remains is mostly client acceptance, target-environment checks, dependency advisories and a synthetic LMS fixture for hosted CI, not new code. Design records for this work live in `docs/improvement/` (`customer-credit-notes-plan.md`, `contact-details-and-statements-plan.md`, `payroll-accounting-client-requests.md`). This paragraph goes stale quickly — the checkboxes in `rules/PLAN.md` are the source of truth, so grep the slice heading rather than trusting a status or line number quoted here. See `rules/PLAN.md` §5 for the slice-by-slice status with the reasoning behind each decision, and `rules/MILESTONES.md` for the client-facing gate view.

## Common Commands

```bash
# First-time setup
composer setup                # install deps, .env, key:generate, migrate --force, npm install, npm run build

# Development
composer run dev              # Starts artisan serve, queue, pail, vite concurrently
npm run dev                   # Vite dev server only
npm run build                 # Production bundle; also regenerates Wayfinder bindings
php artisan horizon           # Real queue supervisor (composer run dev only uses queue:listen)
php artisan pail              # Tail application logs

# Testing
php artisan test --compact                        # Run all tests
php artisan test --compact --filter=testName       # Run specific test
php artisan test --compact tests/Feature/Auth/     # Run test directory
php artisan test --compact tests/Browser/          # Pest 4 browser suite (pest-plugin-browser, Playwright-backed)
php artisan test --compact --testsuite=Architecture  # Suites: Unit, Feature, Architecture, Browser

# Code quality
vendor/bin/pint --dirty --format agent   # Format modified PHP files (run before finalizing)
npm run lint                             # ESLint fix
npm run format                           # Prettier fix
npm run types:check                      # TypeScript type checking
composer stan                            # Larastan v3, level 8 + baseline. Analyses app/config/database/routes,
#                                        # NOT tests/ (Pest closures give ~1,400 false positives there)
composer ci:check                        # Full gate: lint, format, types, phpstan, tests (run before pushing).
#                                        # A local pass does not establish green hosted CI. The workflow now
#                                        # builds ignored Wayfinder bindings before frontend checks and installs
#                                        # the browser runtime. Backend LMS safety/repository tests still need
#                                        # a synthetic LMS fixture; local runs read the existing LMS database.
#                                        # Never import a real school dump to satisfy that CI prerequisite.

# Frontend tests (Vitest)
npm test                                 # Run all Vitest tests
npm run test:watch                       # Watch mode
npx vitest run path/to/file.test.tsx     # Run a single Vitest file
npx vitest run -t "name"                 # Run a single Vitest case by name

# Package manager: use npm. package.json declares pnpm in `packageManager`, but
# pnpm-lock.yaml is gitignored and CI runs `npm ci` against package-lock.json —
# a dependency added with pnpm alone never reaches CI.

# Scaffolding (always pass --no-interaction)
php artisan make:model ModelName --no-interaction
php artisan make:test --pest TestName --no-interaction
php artisan make:controller ControllerName --no-interaction
```

## Architecture

### Backend (layered: Controller → FormRequest → Service → Repository → Model)
- **Controllers** in `app/Http/Controllers/` — grouped by domain (e.g., `Settings/`); thin, delegate to services
- **Form Requests** in `app/Http/Requests/` — mirror controller directory structure
- **Services** in `app/Services/` — business logic, organized by bounded context (`Payroll/`, `Statutory/`)
  - **Payroll breakdowns** — `app/Services/Payroll/Breakdowns/` (Allowances, Deductions, Loans, Adjustments, UnpaidDaysReduction) compose into `PayrollComputationService` → `PayrollComputationResult`. Add new payroll components as breakdowns, not as inline service methods.
  - **Statutory strategies** — `app/Services/Statutory/Strategies/` uses the strategy pattern (`SalaryBandStrategy`, `BracketTableStrategy`, `TieredPercentageStrategy`, `PercentageWithCapStrategy`) resolved via `StatutoryContributionResolver`. New contribution types ship as strategies in this directory.
- **Repositories** in `app/Repositories/` — split into `Contracts/` (interfaces) and `Eloquent/` (implementations); bound in service providers
- **Value Objects** in `app/ValueObjects/` — `Money` (integer centavos), `PayPeriodInput`; never use floats for money
- **Models** in `app/Models/` — `Pas/` for app-owned tables, `Lms/` for read-only LMS tables, `User.php` at root. LMS-connection models throw `app/Exceptions/LmsWriteException.php` on save/delete; the `tests/Feature/LmsReadOnlyTest.php` guardrail keeps this enforced.
- **Policies** in `app/Policies/` — one per model (per coding standards)
- **Concerns (Traits)** in `app/Concerns/` — shared validation rules (e.g., `ProfileValidationRules`, `PasswordValidationRules`)
- **Actions** in `app/Actions/` — single-purpose, state-changing operations grouped by context (`Payroll/`, `Accounting/`, `Payments/`, `Contacts/`, `Employee/`), plus the `Fortify/` classes for user creation and password reset. Payroll run transitions (generate → submit → approve → post → void) and every ledger posting are actions; services hold the computation and lookups they compose.
- **Observers** in `app/Observers/` — model lifecycle hooks. `AuditObserver` writes to the audit log. `SchoolObserver` auto-clones default-school catalog rows onto each new School (see Multi-tenancy).
- **Exports / Imports** in `app/Exports/` and `app/Imports/` — Maatwebsite Excel classes backing the reports and bulk-edit round-trip (`PayrollSummaryReportExport`, `EmployeeHistoryReportExport`, `AuditLogExport`, `StatutoryContributionExport`, `EmployeeBulkEditExport` → `EmployeeBulkEditImport`).
- **Listeners** in `app/Listeners/` — `AssignPayrollRoleOnLogin` maps LMS roles → payroll roles on every login (idempotent via `syncRoles`; config in `config/payroll.php`). Payroll-native users (`lms_user_id IS NULL`, e.g. platform admins) are silently skipped — they manage their roles outside the LMS mapping.
- **Providers** — `FortifyServiceProvider` configures auth views; repository bindings live in their own provider
- **Middleware** — `HandleInertiaRequests` shares props globally (including `auth.user.roles` for React-side gating); `HandleAppearance` manages theme

### Accounting (Phase 5)
The accounting module is a second bounded context layered on the same stack: `app/Actions/Accounting/`, `app/Services/Accounting/` (+ `Reports/`), `app/Http/Controllers/Admin/Accounting/`, the accounting models in `app/Models/Pas/` (ledger, contacts, invoices, credit notes, payments, acknowledgements, statements, numbering series), pages under `resources/js/pages/admin/accounting/`. Money stays integer centavos and tax rates integer basis points (12% = 1200) — never floats. Note the `tests/Architecture/PayrollFloatAuditTest.php` guard scans only `app/Actions/Payroll/` and `app/Services/Payroll/`, so nothing mechanically enforces this in accounting code; it is on you.

Invariants that span files — respect them rather than re-deriving them:
- **One way into the ledger.** Every posting goes through `PostJournalEntry`, which asserts debits === credits in centavos and resolves the period via `AccountingPeriodGuard::resolveOpenPeriodFor()` inside the transaction. Never write `pas_journal_entry_lines` directly, and never re-check `AccountingPeriod::status` locally.
- **Posted entries are immutable.** Correct by reversal (`ReverseJournalEntry`); the original AND the reversal both stay `posted` so they offset. Voiding the original would drop it from `scopePosted()` and understate the account. Guarded by `tests/Feature/Admin/JournalEntryImmutabilityTest.php`.
- **Two failure policies, on purpose.** A ledger failure must NOT fail a payroll post — `LedgerPostingService` logs, leaves `journal_entry_id` null, and is idempotent so the run can be re-posted once the books are ready. A ledger failure MUST fail an invoice approval (`InvoicePostingService`), because a document handed to a third party cannot reach them while the books reject it.
- **Parents are the payers; students are who charges are for.** `pas_contact_students` links them, many-to-many in both directions, with `is_primary_payer` enforced in `ImportLmsStudents` rather than the schema. **One payer gets one contact however many children they have** — duplicating a payer scatters a family's receivable. `pas_contacts.lms_parent_id` is the import's dedupe key, unique **per school** because LMS ids repeat across tenant databases. `pas_invoices.lms_student_id` + `student_name` (a snapshot) record who was taught; `InvoiceRequest` refuses a payer not linked to that student.
- **The LMS read surface now includes `sm_students` and `sm_parents`** (`rules/PLAN.md` §2, amended 2026-08-30). Read through `App\Models\Lms\{Student,Guardian}` on `ReadOnlyModel` only — and note the class is `Guardian`, not `Parent`, because `parent` is a PHP reserved word. `sm_fees_*` stays out of bounds: this system owns the fee schedule. Tests needing student fixtures use `useLmsSqliteMirror()` plus `database/migrations/testing/0001_01_01_create_test_lms_student_tables.php`; the live LMS has one student and cannot exercise the sibling case.
- **Online payments go through a driver seam.** `app/Services/Payments/` holds a `PaymentGateway` contract with PayMongo and Stripe implementations; nothing downstream knows which paid, because both drivers normalise to a `GatewayEvent` DTO. Credentials are **per school** in `pas_payment_gateway_settings`, `encrypted` cast + `auditExclude()` following `School::lms_db_password`, and a secret is **never** sent to the browser (the page gets four masked characters). The webhook at `/schools/{slug}/webhooks/{provider}` is the app's first unauthenticated POST and first CSRF exclusion — its URL carries the slug because `SchoolTenantFinder` would otherwise 404 it before any controller runs. Idempotency is the unique on `pas_gateway_events (provider, external_event_id)`. `RecordGatewayPayment` **composes** `ApplyPaymentAllocations` + `PostPayment` rather than writing payments itself.
- **The gateway's two accounts are defaults, not questions.** `GatewayAccountResolver` answers both: the fee from `ChartOfAccount::SYSTEM_MERCHANT_FEES` (`5250 Bank and Merchant Fees`, seeded and backfilled), the cash by chart CODE from `config('accounting.gateway.default_cash_account_code')` — **deliberately not a system code**, because `PaymentController::cashAccountOptions()` excludes system accounts and giving `1110` one would drop it from the manual payment picker. `PaymentGatewaySetting::isUsable()` asks whether the accounts *resolve*, not whether the columns are set, so a broken chart fails at the settings screen rather than in the webhook after a customer has paid. `RecordGatewayPayment` snapshots the **resolved** ids onto the Payment — the Payment is the reproducibility record, settings are mutable config.
- **Gateway fees split gross from net.** `pas_payments.fee_centavos` holds what the gateway kept; `amount_centavos` stays gross. `PaymentPostingService` debits cash `amount − fee` and the fee to `fee_account_id`, so the receivable clears in full. Posting the net instead would strand every online invoice at `partially_paid`.
- **The public pay page trusts the token, not the slug.** `BelongsToTenant` fails OPEN when no tenant is current, and a guest bypasses `ApplyTenantOverride`'s LMS-pinning — so `InvoicePaymentController` scopes `school_id` explicitly and matches on `pas_invoices.pay_token` too. Every refusal is an identical 404.
- **Document references are internal, configurable, and gap-tolerant.** Every internal reference comes from `InternalDocumentNumberAllocator`. It covers types `sales` / `purchase` / `credit_note` / `payment_acknowledgement` / `contact_statement` (default prefixes `INV` / `BILL` / `CN` / `PA` / `SOA`). Per-school series settings (prefix, padding, start, annual reset) live in `pas_internal_number_series`, and counters live in `pas_internal_number_counters`. Settings are edited through `DocumentNumberingController` → `UpdateDocumentNumbering`. `InvoiceNumberAllocator` is now a thin wrapper over it. The allocator **throws outside a transaction**, takes the school row lock (`OrganisationCurrency::lock()`), then locks the counter. Numbers are allocated **when a draft is created**, and gaps are tolerated. That is fine for an internal reference and NOT for a controlled BIR serial: the old BIR machinery was removed on 2026-08-30, and official issuance numbering is out of scope. Supplier-provided bill references are kept separate from this series.
- **Balances are derived, never stored ad hoc.** `InvoiceBalanceService` is the only place `amount_paid_centavos` comes from, and it counts allocations from **posted** payments only — that is what makes a void restore balances without deleting allocation rows.
- **Control accounts resolve in one place.** `ControlAccountResolver` — a contact's AR/AP account is an override; null falls back to the school's `AR_CONTROL` / `AP_CONTROL` system account (`ChartOfAccount::SYSTEM_*`).
- **The Balance Sheet's earnings are computed, never posted.** There is no year-end close, so `FinancialStatementService::balanceSheet()` folds earlier years' income less expense into Retained Earnings and prints this year's as its own line. A Balance Sheet that reads only equity accounts does not balance. Do not "fix" this by posting a closing entry from a report.
- **A report's Back address is validated, never trusted.** `return_to` arrives in the query string; `ExportsLedgerReports::resolveReturnTo()` accepts it only as a path under `/admin/reports/`. Send a new drill-down through it rather than reading the parameter directly.
- **Reports: keep raw and natural signing apart.** Dr/Cr columns use `debits − credits` (that is what makes a trial balance foot); anything directional goes through `ChartOfAccount::movementCentavos()`. Date ranges filter on the entry's own `date`, never `posted_at`, and must use `dayStart()`/`dayEnd()` — a bare `<= 'Y-m-d'` drops the last day under SQLite's string comparison.
- **Payroll→GL mapping is config**, not code: `config/accounting.php` keys `PayrollLineItem` codes to chart-of-account codes, with per-bucket defaults so an unmapped statutory line lands visibly rather than unbalancing the entry.
- **Roles come from one class.** `app/Policies/Pas/AccountingRoles.php` holds `MANAGE` / `VIEW` / `POST_LEDGER` / `CLOSE_PERIOD`; every accounting policy and the sidebar's `ACCOUNTING_ROLES` cite it. Note `accountant` is seeded but nothing maps to it yet — LMS roles 6/13 map to `payroll-officer`, so gating on `accountant` alone ships a module nobody can open (Open Question 3).

### Multi-tenancy
- **Tenant resolution** — Spatie Multitenancy: every web request resolves a `School` via the `NeedsTenant` middleware (appended in `bootstrap/app.php`). Active tenant: `Tenant::current()`. Platform admins can pivot tenants from the sidebar dropdown; `ApplyTenantOverride` reads the session and re-resolves after auth. Custom Spatie plumbing lives in `app/Multitenancy/` (`Finders/` for tenant resolution, `Tasks/` for switch-time side effects).
- **Middleware priority is pinned** — `ApplyTenantOverride` MUST run before `SubstituteBindings` (explicitly ordered in `bootstrap/app.php → priority([...])`). Without this, route-model-binding for any `BelongsToTenant` model fires with the boot-time default tenant and 404s after a tenant switch.
- **`BelongsToTenant` trait** (`app/Concerns/BelongsToTenant.php`) — applied to every `pas_*` Eloquent model with a `school_id` column. Auto-fills `school_id` from `Tenant::current()` on `creating`, and adds a global scope filtering by it. Catalogs that should be globally shared (e.g., `StatutoryContribution` — national PH BIR/SSS/PhilHealth/Pag-IBIG rates) intentionally do NOT use the trait. `Allowance` and `DeductionType` are per-tenant (each school maintains its own catalog).
- **Per-tenant catalog auto-clone** — `app/Observers/SchoolObserver.php` clones the default school's catalogs onto every newly-created `School` in a single transaction: the flat ones (`pas_allowances`, `pas_deduction_types`) plus the relational ones (`pas_chart_of_accounts`, `pas_tax_rates`), whose intra-set foreign keys (`parent_id`, `account_id`) are remapped by code so a tenant never points at another tenant's rows. Idempotent (skips tables where the new school already has rows). Bypasses Eloquent via raw DB inserts so cloned rows land on the *new* school's id, not `Tenant::current()`.
- **`platform-admin` role** — payroll-native operator role for users with `lms_user_id IS NULL`. A `Gate::before` short-circuit in `AppServiceProvider::registerPlatformAdminGate()` auto-grants every ability — but only when BOTH `lms_user_id IS NULL` AND `hasRole('platform-admin')` (defense in depth). Policies should rely on this short-circuit; do not add `platform-admin` to per-policy allowlists individually. Exception: controllers that gate via direct `hasRole()` / `hasAnyRole()` calls bypass `Gate::before` and DO need the role added — see `AuditLogController::AUDIT_ROLES`, `ReportsController::REPORT_ROLES`, `EmployeeBulkImportController`.
- **Framework tables stay nullable** — 5 Laravel-managed tables (`pas_jobs`, `pas_failed_jobs`, `pas_notifications`, `pas_password_resets`, `pas_job_batches`) keep `school_id` nullable because the framework inserts via raw query builder, bypassing the trait. Domain tables are NOT NULL.

### Frontend
- **Pages** in `resources/js/pages/` — Inertia page components, auto-resolved by Vite
- **Layouts** in `resources/js/layouts/` — `AppLayout` (sidebar + header), `AuthLayout`, `SettingsLayout`
- **Components** in `resources/js/components/` — Radix UI primitives styled with Tailwind (shadcn/ui pattern), using `class-variance-authority` for variants
  - **Edit-sheet pattern** — `resources/js/components/edit-sheet.tsx` is the reusable CRUD sheet shell; domain wrappers (`allowance-edit-sheet.tsx`, etc.) compose it. Reach for it before building a new dialog/form from scratch.
- **Hooks** in `resources/js/hooks/` — check here before writing a new hook (`use-table-filters`, `use-flash-toast`, `use-payroll-preview` are the domain-bearing ones).
- **Types** in `resources/js/types/` — shared TypeScript interfaces, one module per domain, plus `pagination`, `navigation`, `ui`. Reuse these before adding new ones.
- **Role gating** — Spatie roles are merged into `auth.user.roles` on every render via `HandleInertiaRequests`. Gate UI by reading `auth.user.roles` from page props, not by refetching. Backend authorization still goes through Policies.
- **Wayfinder** — auto-generated typed route functions in `resources/js/wayfinder/`; import from `@/actions/` (controllers) or `@/routes/` (named routes). The Vite plugin regenerates these on `vite dev` / `vite build`. If you add a backend route and TypeScript can't resolve it from `@/routes/...`, restart `npm run dev` (or run `npm run build`) to regenerate the bindings.

### Routes
- `routes/web.php` — the only file registered in `bootstrap/app.php`; it `require`s `settings.php` and `admin.php` at the bottom. Holds welcome, dashboard, the employee directory and its nested write-only resources (deductions, allowances, loans, adjustments), the payroll preview, and the guest-reachable `/schools/{slug}/pay/{token}` + `/schools/{slug}/webhooks/{provider}` routes
- `routes/admin.php` — **most domain routes live here**, all under the `/admin` prefix and `admin.` name (payroll runs, pay periods, allowances, deduction types, schools, audit log, reports, contribution tables, employee bulk import, and the whole accounting module: chart of accounts, tax rates, accounting periods, journal, contacts, invoices, payments, opening balances, ledger reports). Static segments and action routes are registered before `{wildcard}` route-model-binding params (see the `contribution-tables/template` and `accounting-periods/{accountingPeriod}/close` comments) — keep that ordering when adding routes.
- `routes/settings.php` — settings pages (profile, security, appearance)
- `routes/console.php` — scheduled commands: `horizon:snapshot` every 5 min, and `invoices:generate-recurring` daily at 19:00 UTC (03:00 Manila). The schedule stays in UTC on purpose and the command resolves "today" in Manila itself; the overlap mutex is pinned to redis via `Schedule::useCache('redis')` because the default cache store has no locks table. Read the comments there before changing either.
- Auth routes registered by Fortify automatically; the Horizon dashboard is served at `/horizon`

### School access and payroll approval

- `/admin/school-access` manages existing, school-bound payroll users. Native platform administrators manage `super-admin` (displayed as School admin); school administrators manage `payroll-approver` in their own school. Grants require current eligible LMS staff; former staff remain visible for revocation.
- `UpdateSchoolRoleAssignment` and login sync lock the school, user and assignment records. Disabled assignment rows are intentional revocations: never delete them during login or let LMS mapping restore a revoked role. Run `RoleSeeder` when deploying the additive assignment migration.
- `payroll-approver` adds payroll-run review and approval only. Posting and voiding remain administrator abilities. The action rechecks current roles and the creator/recalculation/submitter audit evidence under locks; native platform administrators cannot approve self-prepared payroll either. Do not backfill or rewrite finalized approvals.
- Resolve identities using `(school_id, lms_user_id)`, never email alone or payroll/LMS ID equality. Payroll IDs may differ from LMS IDs; employee-profile ownership uses the LMS ID in the current school.

### Deployment
- Deployed with **Laravel Forge**: site `payroll-accounting-system-j9dyujez.on-forge.com` (site id 3179040) on server `portfolio-server` (id 1201282, PHP 8.4, MySQL 8.4, Ubuntu 24.04, Singapore), pulling `main` from `github.com/jokerxvier/payroll-accounting-system`. The server is **shared with other unrelated sites**, so never run server-wide commands or restart shared services there.
- The API token is `LARAVEL_FORGE_TOKEN` in `.env` (untracked; never echo it). Forge's current API is organisation-scoped and returns JSON:API: `https://forge.laravel.com/api/orgs/jokerxvier/servers/{server}/sites/{site}` with `Authorization: Bearer …`. The legacy `/api/v1/...` paths return 404.
- Deploying, editing the site `.env`, or running commands on the server is outward-facing: confirm with the user first. The production-safety rules under Database apply there in full. Deploy prerequisites beyond `migrate` (`storage:link`, the scheduler, Horizon, SMTP) are listed in `rules/PLAN.md` §6 "Deployment steps that are not `migrate`".

### Database
- MySQL. The two databases are physically split in dev: app-owned `pas_*` tables live in `DB_DATABASE` (`payroll_acct_db`), and the read-only LMS tables in `LMS_DB_DATABASE` (`payroll_db`) on the `lms` connection. Check `.env` before assuming — the split is env-driven, and the connections were originally configured to mirror one database
- App-owned tables carry the `pas_` prefix; LMS tables (`sm_*`, `users`, `roles`, etc.) are read-only
- Redis-backed sessions, cache, and queue (configured to avoid colliding with LMS framework tables). Queues are processed by **Laravel Horizon** (`config/horizon.php`, dashboard at `/horizon`, authorized via a `viewHorizon` gate). `composer run dev` uses `queue:listen` for local work; run `php artisan horizon` to exercise the real supervisor. Activate the `configuring-horizon` skill for any Horizon change.
- Two guardrail tests enforce DB safety; do not weaken or skip them, and run them after any migration or LMS-touching change: `tests/Feature/LmsReadOnlyTest.php` (no writes to LMS tables) and `tests/Feature/MigrationSafetyTest.php` (every migration is `pas_`-prefixed and reversible)
- **Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` or `db:wipe` — with or without `--env=testing`.** There is no `.env.testing` in this repo, so `--env=testing` falls back to `.env` and the command lands on the real `payroll_acct_db`. The sqlite `:memory:` settings in `phpunit.xml` apply to Pest/PHPUnit only, never to artisan. Use incremental `migrate` to move forward, `migrate:status` to inspect, and a Pest run to prove a migration works. If a task genuinely needs a rebuild, stop and ask the user to run it.
- Tests default to in-memory sqlite (configured in `phpunit.xml`). **Never override with `DB_CONNECTION=mysql php artisan test`** — `RefreshDatabase` against the dev MySQL connection wipes it, LMS tables included (`sm_*`, `users`, `roles`). A real-MySQL test run is something to ask the user for, not to set up yourself.
- The suite is not fully hermetic: the `lms` connection still points at the live MySQL `payroll_db` under test, and tests that read real LMS rows (`LmsReadOnlyTest`, `EmployeeRepositoryTest`, `BackfillPasUsersSeederTest`) depend on it. Tests that need LMS fixtures instead call `useLmsSqliteMirror()` (defined in `tests/Pest.php`) to re-point `lms` at the in-memory sqlite.

### Tests
- `tests/` is split into `Architecture/`, `Feature/`, `Unit/`, and `Browser/` (Playwright via pest-plugin-browser). Feature tests are organized by domain. Accounting coverage is spread out: mostly `Feature/Admin/*ControllerTest.php` plus `Feature/Services/` (posting, balances, ledger reports); `Feature/Accounting/` holds only the recurring-invoice and invoice-email tests, and PDF rendering lives in `Feature/Invoices/` and `Feature/Payslips/`.
- `tests/Pest.php` does real work in its `beforeEach` for `Feature` and `Browser`: `RefreshDatabase`, seeds `RoleSeeder` + `SchoolSeeder`, and calls `makeCurrent()` on the `slug=default` school — Spatie skips tenant auto-resolution in console, so without this `NeedsTenant` aborts every HTTP test. `Unit` and `Architecture` tests get none of it (no booted app in `Architecture`).
- **Global test helpers must be unique across the whole suite.** A top-level `function foo()` in a Pest file is a plain global; a second file declaring the same name is a fatal "Cannot redeclare" that kills the full run with no output while each file passes alone. `tests/Architecture/TestHelperUniquenessTest.php` guards it. Shared helpers go in `tests/Pest.php`.
- `database/migrations/testing/` holds sqlite stand-ins for LMS-owned tables (`users`, student tables), loaded only in the `testing` env by `TestingMigrationsServiceProvider`. They live outside `database/migrations/` so `MigrationSafetyTest`'s `pas_`-prefix rule does not flag them.
- `tests/Architecture/PayrollFloatAuditTest.php` string-scans `app/{Actions,Services}/Payroll/` for `(float)`, `floatval`, and bare `round(` — extend its directory list if you want the same guarantee over `app/Services/Accounting/`.
- Vitest config is at `vitest.config.ts`; setup file is `resources/js/__tests__/setup.ts` (jsdom + `@testing-library/jest-dom`). Frontend tests live next to their subjects under `resources/js/**/__tests__/`.

## Skills

Domain-specific skills are installed in `.agents/skills/` and `.claude/skills/` (shadcn, vercel-react-best-practices, git-commit, frontend-design, etc.). Activate the relevant skill when working in that domain — Laravel Boost handles the general activation policy.

Always activate `/frontend-design:frontend-design` when creating or modifying frontend UI pages and components.

**Dates in the UI always use `<DatePicker>`** from `@/components/ui/date-picker` — never `<Input type="date">`. Its `value` is `'YYYY-MM-DD'` or `''`, matching an Inertia `useForm` string field, and it carries its own Clear. This applies to date filters above all: a native input cannot be cleared once set. See `rules/CODING_STANDARDS_REACT.md` §8 for the layout caveat (the trigger is `inline-flex`, so put the width on the wrapper).

**Date filtering on the server goes through `App\Support\DayBoundary`**, never a bare `'Y-m-d'` comparison. A `date` column compared to a plain date string silently drops the last day of the range under SQLite, because Eloquent's date cast writes `Y-m-d H:i:s` and the comparison becomes a string compare.

Two MCP servers are wired in `.mcp.json`: `laravel-boost` (`php artisan boost:mcp` — app introspection, docs search, read-only DB queries) and `shadcn` (component registry). Prefer Boost's `database-query` / `database-schema` over raw tinker SQL.

## Subagents

Project-specific subagents live in `.claude/agents/*.md` and are auto-loaded by Claude Code. They are the **preferred delegation targets** for this project — choose them over generic agents (`general-purpose`, `module-builder`, etc.) for any non-trivial task.

| Agent | Use it for | Tools |
|---|---|---|
| `project-manager` | "What's next?", scope checks, phase status, gate readiness, status summaries — read-only | Read, Grep, Glob, WebSearch |
| `backend-developer` | Migrations, models, repositories, services, actions, FormRequests, policies, controllers, jobs, Pest tests | Read, Write, Edit, Grep, Glob, Bash |
| `frontend-designer` | React pages, components, hooks, TypeScript types, Tailwind/shadcn UI, Vitest tests (no Zustand stores in repo today; reach for one only if local hook state stops scaling) | Read, Write, Edit, Grep, Glob, Bash |
| `qa` | Writing tests, verifying acceptance criteria, regression analysis, performance/N+1/accessibility/security audits | Read, Write, Edit, Grep, Glob, Bash |
| `git-expert` | Branches, commits, merges, rebases, conflicts, PRs, releases. Enforces "no Claude co-author trailer" | Read, Bash, Grep, Glob |

### Standard delegation flow

For most features:
1. **`project-manager`** confirms the work is in the current phase per `rules/PLAN.md`.
2. **`backend-developer`** ships migrations / models / services / Pest tests.
3. **`frontend-designer`** ships pages / components / Vitest tests on top.
4. **`qa`** verifies acceptance criteria, runs the guardrail tests (`LmsReadOnlyTest`, `MigrationSafetyTest`), and audits regressions.
5. **`git-expert`** commits and pushes with proper hygiene (no Claude co-author trailer).

For a bug fix: `qa` writes a failing test → `backend-developer` or `frontend-designer` fixes → `qa` re-verifies → `git-expert` commits.

If a task is genuinely trivial (single-line change, typo, rename within one file), do it directly without spawning a subagent. The bar is "would another set of eyes meaningfully improve this?" — if yes, delegate.

See `.claude/agents/README.md` for the full routing table and document hierarchy.

## Project Rules

Before making changes, read the relevant rule files in `rules/`. `AGENTS.md` at the repo root is a short contributor guide (structure, commands, style, Conventional Commits) for non-Claude agents; this file is the fuller source, and `rules/AGENTS.md` is an older copy of the Boost block. Do not hand-edit anything inside `<laravel-boost-guidelines>`; it is overwritten on the next update.

- `rules/PLAN.md` — 16-week phased delivery plan: scope and non-goals, phase breakdown (Foundation → Computation Engine → Batch Processing → Reports/Launch), acceptance gates, client dependencies, risk register, and what's deferred to v2 (general ledger, e-filing, year-end annualization)
- `rules/CODING_STANDARDS_LARAVEL.md` — Backend architecture: Repository + Service + Action layered pattern, money as integer centavos via `Money` value object, double-entry accounting invariants, domain integrity (period locks, voiding instead of deleting), `declare(strict_types=1)` on every PHP file, Policy per model
- `rules/CODING_STANDARDS_REACT.md` — Frontend architecture: TypeScript strict mode, Inertia patterns, component conventions, hooks, state management, forms, data fetching, routing, performance, error handling, testing
- `rules/RULES.md` — UI implementation rules: semantic color tokens only (never raw hex), `<Money>` component for all currency, `<PageHeader>` on every page, shadcn/ui composition patterns, financial table conventions, status badge variants
- `docs/improvement/` — design write-ups and implementation/validation records (`payroll-accounting-client-requests.md` holds the W0–W9 reviews and the confirmed decision codes PLAN.md cites; `customer-credit-notes-plan.md`; `contact-details-and-statements-plan.md`; older `multi-tenant-payroll.md`, `plan-2.md`). Background reasoning, not binding rules; `rules/PLAN.md` is authoritative on scope.
- `rules/THEME.md` — Visual design spec: warm cream/charcoal palette, Book Cloth orange accent, Inter/Source Serif 4/JetBrains Mono font stack, spacing rhythm, elevation levels, print styles

## Workflow Rules

### Track progress in PLAN.md
After finishing any task that appears in `rules/PLAN.md`, mark it as completed in that file before moving on. Use Markdown checkbox syntax (`- [x]`) for ticked items and (`- [ ]`) for outstanding items. Do this every time a task ships, not in batches at the end of a phase. The diff of `rules/PLAN.md` is the audit trail of what shipped.

### Git commit policy
Do NOT include a `Co-Authored-By: Claude` (or any other Claude/Anthropic) trailer in commit messages. Commits should be authored by the human user only. The default Claude Code commit-message template that adds the trailer must be omitted for this project.

### Delegate substantial work to project subagents
For any non-trivial task, prefer the project-specific subagents in `.claude/agents/` over generic ones. Match the task to the agent's domain (see the Subagents section above). When the routing isn't obvious, start with `project-manager` for a scope check; it will name the right next agent. Only do work directly when it's truly small (a typo, a single-line fix, an obvious rename) — anything that touches multiple files or multiple layers should be delegated.

### Register every new page in the sidebar
Every new authenticated Inertia page must have a corresponding entry in the navigation. Navigation is defined in `resources/js/lib/workspaces.ts` (the payroll and accounting workspaces plus the administration hub; `app-sidebar.tsx` and `app-header.tsx` render it, and `resources/js/lib/__tests__/workspaces.test.ts` covers it). Add the item to the matching `*NavItems` array there, importing the route helper from `@/routes/<resource>` (Wayfinder) and a Lucide icon. Public/auth pages (login, register, forgot password) and settings pages (already grouped under their own layout) are exempt. If a page should only appear for certain roles, gate it with the item's `roles` field rather than omitting it. The diff of `workspaces.ts` is the audit trail of what's reachable.

### Sidebar gating must mirror the page's authorization
Every gated nav item uses a constant at the top of `resources/js/lib/workspaces.ts` (`EMPLOYEE_DIRECTORY_ROLES`, `PAYROLL_MAKER_ROLES`, `PAYROLL_RUN_READ_ROLES`, `CATALOG_READ_ROLES`, `ACCOUNTING_ROLES`, `LEDGER_POSTING_ROLES`, `PAYMENT_GATEWAY_ROLES`, `SCHOOL_ACCESS_ROLES`, `AUDIT_ROLES`, `SCHOOLS_ADMIN_ROLES`, …) that names the roles allowed by the page's policy or controller gate. Adding or modifying a policy MUST update the matching sidebar constant in the same PR — the visible-to-role set must equal the page's policy/gate set, not merely a subset. This prevents two failure modes: dead links (visible nav → 403 on click) and hidden-but-allowed pages (the user can't find the page they're authorized for). When you add a sidebar constant, cite the source policy in a one-line comment above it. `platform-admin` is included in every constant because `Gate::before` auto-grants it backend-side; the sidebar mirrors that visibility.

### File uploads and PDF images
`app/Services/SchoolLogo.php` is the only stored-upload path in the app and the
precedent for any other. Copy it rather than inventing a second shape: the
`public` disk, a content-hashed filename so the URL is immutable, an extension
taken from the **validated** mime and never from the client filename, and
`mimes:png,jpg,jpeg` — never SVG, which is a script-bearing document and
becomes stored XSS the moment it is served back.

`php artisan storage:link` must be run once per environment or every uploaded
image 404s.

Anything an image goes into a **PDF**: dompdf runs with `enable_remote` off
(there is no `config/dompdf.php`, so vendor defaults apply) and silently
refuses `http(s)` sources — `Storage::url()` renders nothing, with no error.
Pass a base64 `data:` URI, and size it with an explicit `height` plus
`width: auto`, because dompdf honours `max-height` unreliably. A resolver that
cannot find the file must return null, not throw: a missing logo must never
take payroll's PDF generation down.

### Pages never import from pages
Every file under `resources/js/pages` is a lazy entry of the production build, and `app.blade.php` asks Vite for it by source path. A page imported by another page gains a second importer, the bundler folds it into a shared chunk, and its manifest key disappears: rendering it throws "Unable to locate file in Vite manifest" on the next fresh build, and only then. Anything two pages share goes in `resources/js/components`. `tests/Architecture/PageImportsTest.php` enforces it.

For the same reason `resources/js/app.tsx` resolves pages itself rather than leaving it to the Inertia Vite plugin: the plugin's default glob cannot exclude `__tests__`, and a test is an importer too. Do not remove the `resolve` callback or the `!./pages/**/__tests__/**` pattern.

### Never wrap pages in AppLayout
The global Inertia resolver in `resources/js/app.tsx` automatically wraps every authenticated page in `AppLayout`. Page components must NOT import or wrap with `<AppLayout>` themselves — doing so renders a second `SidebarProvider` inside the first, injecting a phantom 256 px gap that pushes all page content right by the sidebar width. The correct pattern is:

```tsx
export default function Page() {
    return (
        <>
            <Head title="..." />
            <div className="space-y-6 p-4">{/* content */}</div>
        </>
    );
}

Page.layout = {
    breadcrumbs: [{ title: '...', href: '...' }],
};
```

The resolver keys off the page name's prefix: `auth/` gets `AuthLayout`, `settings/` gets `[AppLayout, SettingsLayout]`, and `welcome` and `public/` get **no layout** — customer-facing pages draw their own chrome, because `AppLayout` reads `auth.user` and a guest paying an invoice has none. Put a new guest page under `resources/js/pages/public/`. Settings pages inherit the same rule (no manual `<AppLayout>` wrap). Reach for the static `Component.layout = { breadcrumbs }` to pass breadcrumbs into the resolved layout, mirroring `resources/js/pages/dashboard.tsx`.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.4
- inertiajs/inertia-laravel (INERTIA_LARAVEL) - v3
- laravel/fortify (FORTIFY) - v1
- laravel/framework (LARAVEL) - v13
- laravel/horizon (HORIZON) - v5
- laravel/prompts (PROMPTS) - v0
- laravel/wayfinder (WAYFINDER) - v0
- larastan/larastan (LARASTAN) - v3
- laravel/boost (BOOST) - v2
- laravel/mcp (MCP) - v0
- laravel/pail (PAIL) - v1
- laravel/pint (PINT) - v1
- laravel/sail (SAIL) - v1
- pestphp/pest (PEST) - v4
- phpunit/phpunit (PHPUNIT) - v12
- @inertiajs/react (INERTIA_REACT) - v3
- react (REACT) - v19
- tailwindcss (TAILWINDCSS) - v4
- @laravel/vite-plugin-wayfinder (WAYFINDER_VITE) - v0
- eslint (ESLINT) - v9
- prettier (PRETTIER) - v3

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Always use `search-docs` before making code changes. Do not skip this step. It returns version-specific docs based on installed packages automatically.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.
- To check environment variables, read the `.env` file directly.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== herd rules ===

# Laravel Herd

- The application is served by Laravel Herd at `https?://[kebab-case-project-dir].test`. Use the `get-absolute-url` tool to generate valid URLs. Never run commands to serve the site. It is always available.
- Use the `herd` CLI to manage services, PHP versions, and sites (e.g. `herd sites`, `herd services:start <service>`, `herd php:list`). Run `herd list` to discover all available commands.

=== tests rules ===

# Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

## Pest

- This project uses Pest for testing. Create tests: `php artisan make:test --pest {name}`.
- The `{name}` argument should not include the test suite directory. Use `php artisan make:test --pest SomeFeatureTest` instead of `php artisan make:test --pest Feature/SomeFeatureTest`.
- Run tests: `php artisan test --compact` or filter: `php artisan test --compact --filter=testName`.
- Do NOT delete tests without approval.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
