import {
    BarChart3,
    BookOpen,
    BookText,
    Contact as ContactIcon,
    Building2,
    Calculator,
    CalendarDays,
    CalendarClock,
    ChartNoAxesCombined,
    ReceiptText,
    CalendarRange,
    FileInput,
    FileSearch,
    FileText,
    CreditCard,
    Coins,
    FileStack,
    FileUp,
    Landmark,
    LayoutGrid,
    MinusCircle,
    Percent,
    PlayCircle,
    Scale,
    ScrollText,
    PlusCircle,
    Settings2,
    ShieldCheck,
    Sigma,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as adminAccountingPeriodsIndex } from '@/routes/admin/accounting-periods';
import { index as adminAllowancesIndex } from '@/routes/admin/allowances';
import { index as adminAuditLogsIndex } from '@/routes/admin/audit-logs';
import { index as adminChartOfAccountsIndex } from '@/routes/admin/chart-of-accounts';
import { index as adminContactsIndex } from '@/routes/admin/contacts';
import { index as adminContributionTablesIndex } from '@/routes/admin/contribution-tables';
import { index as adminCreditNotesIndex } from '@/routes/admin/credit-notes';
import { index as adminCurrenciesIndex } from '@/routes/admin/currencies';
import { index as adminDeductionTypesIndex } from '@/routes/admin/deduction-types';
import { index as adminDocumentNumberingIndex } from '@/routes/admin/document-numbering';
import { index as adminInvoicesIndex } from '@/routes/admin/invoices';
import { index as adminJournalEntriesIndex } from '@/routes/admin/journal-entries';
import { index as adminOpeningBalancesIndex } from '@/routes/admin/opening-balances';
import { index as adminOpeningItemsIndex } from '@/routes/admin/opening-items';
import { edit as adminOrganisationEdit } from '@/routes/admin/organisation';
import { index as adminPayPeriodsIndex } from '@/routes/admin/pay-periods';
import { index as adminPaymentGatewaysIndex } from '@/routes/admin/payment-gateways';
import { index as adminPaymentsIndex } from '@/routes/admin/payments';
import { index as adminPayrollRunsIndex } from '@/routes/admin/payroll-runs';
import { index as adminRecurringInvoicesIndex } from '@/routes/admin/recurring-invoices';
import {
    accountingDashboard as adminAccountingDashboard,
    accountingTax as adminAccountingTaxReport,
    creditNotes as adminCreditNoteReport,
    payrollTax as adminPayrollTaxReport,
    payrollSummary,
    employeeHistory,
    balanceSheet as adminBalanceSheetReport,
    generalLedger as adminGeneralLedgerReport,
    incomeStatement as adminIncomeStatementReport,
    invoiceDashboard as adminInvoiceDashboard,
    journalReport as adminJournalReport,
    trialBalance as adminTrialBalanceReport,
} from '@/routes/admin/reports';
import { index as adminContactStatementsIndex } from '@/routes/admin/reports/contact-statements';
import { index as adminSchoolAccessIndex } from '@/routes/admin/school-access';
import { index as adminSchoolsIndex } from '@/routes/admin/schools';
import { index as adminTaxRatesIndex } from '@/routes/admin/tax-rates';
import { show as workspaceHubShow } from '@/routes/admin/workspaces';
import { index as employeesIndex } from '@/routes/employees';
import { show as payrollPreviewShow } from '@/routes/payroll/preview';
import type { NavItem, NavSubGroup } from '@/types';

/**
 * Sidebar visibility constants — each one mirrors the role list in a
 * specific backend policy or controller gate. Keep these in sync with the
 * source of truth on every PR. Per CLAUDE.md "Sidebar gating must mirror
 * the page's authorization": the visible-to-role set must equal the
 * page's policy/gate set.
 */

// Mirrors EmployeeProfilePolicy::viewAny() + the global Gate::before
// in AuthServiceProvider that short-circuits every policy for
// `platform-admin` (the cross-tenant operator role). Platform admins see
// every section within whichever tenant they've switched to.
const EMPLOYEE_DIRECTORY_ROLES = [
    'platform-admin',
    'super-admin',
    'payroll-officer',
    'hr',
    'auditor',
] as const;

// Mirrors PayrollPreviewPolicy::preview() (Gate) and PayrollRunPolicy::viewAny()
// + ReportsController::REPORT_ROLES. The "maker" half of the maker-checker
// payroll workflow. Platform admins included via the Gate::before
// short-circuit.
const PAYROLL_MAKER_ROLES = [
    'platform-admin',
    'super-admin',
    'payroll-officer',
    'hr',
] as const;

// PayrollRunPolicy::viewAny also grants the dedicated approval role.
const PAYROLL_RUN_READ_ROLES = [...PAYROLL_MAKER_ROLES, 'payroll-approver'];
const SCHOOL_ACCESS_ROLES = ['platform-admin', 'super-admin'] as const;

// Mirrors viewAny() on AllowancePolicy, DeductionTypePolicy,
// StatutoryContributionPolicy, and PayPeriodPolicy. Catalog read-only for
// makers; catalog mutation is super-admin (gated server-side via `can`).
const CATALOG_READ_ROLES = [
    'platform-admin',
    'super-admin',
    'payroll-officer',
    'hr',
] as const;

// Mirrors App\Policies\Pas\AccountingRoles::VIEW — the role list shared by
// ChartOfAccountPolicy, TaxRatePolicy, and AccountingPeriodPolicy. Read
// access is the union; mutation and the narrower period close/reopen are
// gated server-side and surfaced per row via `can` flags. `payroll-officer`
// is present because config/payroll.php maps the LMS "Accountant" role to it
// (see the AccountingRoles docblock). Platform admins included via the
// Gate::before short-circuit.
const ACCOUNTING_ROLES = [
    'platform-admin',
    'super-admin',
    'accountant',
    'payroll-officer',
    'auditor',
] as const;

// Mirrors App\Policies\Pas\PaymentGatewaySettingPolicy, which reuses
// AccountingRoles::PAYMENT_GATEWAY — the narrowest list in the module. A
// leaked secret key moves money, so this sits with super-admin alone.
const PAYMENT_GATEWAY_ROLES = ['platform-admin', 'super-admin'] as const;

// Mirrors App\Policies\Pas\JournalEntryPolicy::postOpeningBalance, which
// reuses AccountingRoles::POST_LEDGER — narrower than ACCOUNTING_ROLES above,
// which is why Backlog Recording is its own group rather than items inside
// Accounting. Showing it to the wider accounting set would be a dead link:
// `payroll-officer` and `auditor` can read the ledger but cannot post the
// books open.
const LEDGER_POSTING_ROLES = [
    'platform-admin',
    'super-admin',
    'accountant',
] as const;

// Mirrors AuditLogController::ALLOWED_ROLES.
const AUDIT_ROLES = ['platform-admin', 'super-admin', 'auditor'] as const;

// Mirrors app/Policies/Pas/SchoolPolicy.php — platform-admin only
// (payroll-native users with no LMS counterpart). The role is gated by
// lms_user_id IS NULL on the backend. The shared permission map is the
// authority for this identity check; roles are only a legacy fallback.
const SCHOOLS_ADMIN_ROLES = ['platform-admin'] as const;

const employeeNavItems: NavItem[] = [
    {
        title: 'Employees',
        href: employeesIndex(),
        icon: Users,
    },
];

const payrollNavItems: NavItem[] = [
    {
        title: 'Preview',
        href: payrollPreviewShow(),
        icon: Calculator,
        roles: PAYROLL_MAKER_ROLES,
    },
    {
        title: 'Payroll runs',
        href: adminPayrollRunsIndex(),
        icon: PlayCircle,
    },
    {
        title: 'Payroll summary',
        href: payrollSummary(),
        icon: BarChart3,
        roles: PAYROLL_MAKER_ROLES,
    },
    {
        title: 'Employee history',
        href: employeeHistory(),
        icon: Users,
        roles: PAYROLL_MAKER_ROLES,
    },
    {
        title: 'Payroll tax report',
        hideKey: 'payroll.tax-report',
        href: adminPayrollTaxReport(),
        icon: Percent,
        roles: PAYROLL_MAKER_ROLES,
    },
];

const catalogNavItems: NavItem[] = [
    {
        title: 'Contribution tables',
        href: adminContributionTablesIndex(),
        icon: ShieldCheck,
    },
    {
        title: 'Deduction types',
        href: adminDeductionTypesIndex(),
        icon: MinusCircle,
    },
    {
        title: 'Allowances',
        href: adminAllowancesIndex(),
        icon: PlusCircle,
    },
    {
        title: 'Pay periods',
        href: adminPayPeriodsIndex(),
        icon: CalendarDays,
    },
];

/**
 * Accounting, in four runs rather than eleven flat links.
 *
 * The grouping is the module's own shape made visible: what you do daily,
 * what those postings land in, what you read back, and what is configured
 * once. A flat list gave no clue which was which.
 *
 * Two items carry their own `roles` because their pages are gated far more
 * narrowly than the rest of Accounting. They used to be separate top-level
 * groups for exactly that reason; folding them in here is only safe because
 * `NavItem.roles` now enforces the same narrowing per item.
 */
const accountingNavGroups: NavSubGroup[] = [
    {
        label: 'Transactions',
        items: [
            // Invoices, bills, payments and contacts all answer to
            // AccountingRoles::VIEW, the same set as the group gate, so none
            // needs its own `roles`.
            {
                title: 'Invoices',
                hideKey: 'accounting.invoices',
                href: adminInvoicesIndex(),
                icon: FileText,
            },
            // CreditNotePolicy uses AccountingRoles::VIEW, matching this group.
            {
                title: 'Credit notes',
                hideKey: 'accounting.credit-notes',
                href: adminCreditNotesIndex(),
                icon: MinusCircle,
            },
            // Bills share the invoice controller and policy — the `type`
            // filter is what separates them. Its own entry because a screen
            // reachable only by hand-editing a query string is not reachable.
            // Same gate as the group: whoever may see invoices may see the
            // standing instructions that raise them.
            {
                title: 'Recurring invoices',
                hideKey: 'accounting.recurring-invoices',
                href: adminRecurringInvoicesIndex(),
                icon: CalendarClock,
            },
            {
                title: 'Bills',
                hideKey: 'accounting.bills',
                href: adminInvoicesIndex({ query: { type: 'purchase' } }),
                icon: FileInput,
            },
            {
                title: 'Payments',
                hideKey: 'accounting.payments',
                href: adminPaymentsIndex(),
                icon: Wallet,
            },
            {
                title: 'Contacts',
                hideKey: 'accounting.contacts',
                href: adminContactsIndex(),
                icon: ContactIcon,
            },
        ],
    },
    {
        label: 'Books',
        items: [
            {
                title: 'Chart of accounts',
                hideKey: 'accounting.chart-of-accounts',
                href: adminChartOfAccountsIndex(),
                icon: BookOpen,
            },
            {
                title: 'Journal',
                hideKey: 'accounting.journal',
                href: adminJournalEntriesIndex(),
                icon: BookText,
            },
        ],
    },
    {
        label: 'Reports',
        items: [
            // LedgerReportController and FinancialDashboardController both
            // authorize through JournalEntryPolicy::viewAny — reading a report
            // is reading the ledger — which is AccountingRoles::VIEW again.
            {
                title: 'Accounting overview',
                hideKey: 'accounting.dashboard',
                href: adminAccountingDashboard(),
                icon: ChartNoAxesCombined,
            },
            {
                title: 'Invoice summary',
                hideKey: 'accounting.invoice-dashboard',
                href: adminInvoiceDashboard(),
                icon: ReceiptText,
            },
            // CreditNoteReportController authorizes through
            // CreditNotePolicy::viewAny, which is AccountingRoles::VIEW.
            {
                title: 'Credit note report',
                hideKey: 'accounting.credit-note-report',
                href: adminCreditNoteReport(),
                icon: MinusCircle,
            },
            {
                title: 'Contact statements',
                hideKey: 'accounting.contact-statements',
                href: adminContactStatementsIndex(),
                icon: FileText,
            },
            // FinancialStatementController authorizes the same way, through
            // the shared ExportsLedgerReports::authorizeLedgerRead().
            {
                title: 'Balance sheet',
                hideKey: 'accounting.balance-sheet',
                href: adminBalanceSheetReport(),
                icon: Landmark,
            },
            {
                title: 'Income statement',
                hideKey: 'accounting.income-statement',
                href: adminIncomeStatementReport(),
                icon: TrendingUp,
            },
            {
                title: 'Trial balance',
                hideKey: 'accounting.trial-balance',
                href: adminTrialBalanceReport(),
                icon: Scale,
            },
            {
                title: 'General ledger',
                hideKey: 'accounting.general-ledger',
                href: adminGeneralLedgerReport(),
                icon: ScrollText,
            },
            {
                title: 'Journal report',
                hideKey: 'accounting.journal-report',
                href: adminJournalReport(),
                icon: Sigma,
            },
            {
                title: 'Accounting tax report',
                hideKey: 'accounting.tax-report',
                href: adminAccountingTaxReport(),
                icon: Percent,
            },
        ],
    },
    {
        label: 'Settings',
        items: [
            // The school's own letterhead. Same gate as payment gateways —
            // both are things a school presents to the outside world.
            {
                title: 'Organization',
                hideKey: 'accounting.organisation',
                href: adminOrganisationEdit(),
                icon: Building2,
                roles: PAYMENT_GATEWAY_ROLES,
            },
            // Document-numbering settings are super-admin/platform-admin only.
            {
                title: 'Document numbering',
                hideKey: 'accounting.document-numbering',
                href: adminDocumentNumberingIndex(),
                icon: ScrollText,
                roles: PAYMENT_GATEWAY_ROLES,
            },
            {
                title: 'Tax rates',
                hideKey: 'accounting.tax-rates',
                href: adminTaxRatesIndex(),
                icon: Percent,
            },
            {
                title: 'Accounting periods',
                hideKey: 'accounting.periods',
                href: adminAccountingPeriodsIndex(),
                icon: CalendarRange,
            },
            // Mirrors JournalEntryPolicy::postOpeningBalance — POST_LEDGER,
            // narrower than the Accounting group gate.
            {
                title: 'Opening balances',
                hideKey: 'accounting.opening-balances',
                href: adminOpeningBalancesIndex(),
                icon: FileUp,
                roles: LEDGER_POSTING_ROLES,
            },
            // Same policy ability as opening balances: recording the documents
            // behind the opening receivable is the same act of migration,
            // done by the same person in the same sitting.
            {
                title: 'Opening items',
                hideKey: 'accounting.opening-items',
                href: adminOpeningItemsIndex(),
                icon: FileStack,
                roles: LEDGER_POSTING_ROLES,
            },
            // Mirrors PaymentGatewaySettingPolicy — the narrowest list in the
            // module, because a leaked secret key moves money.
            {
                title: 'Payment gateways',
                hideKey: 'accounting.payment-gateways',
                href: adminPaymentGatewaysIndex(),
                icon: CreditCard,
                roles: PAYMENT_GATEWAY_ROLES,
            },
        ],
    },
];

const auditNavItems: NavItem[] = [
    {
        title: 'Audit log',
        href: adminAuditLogsIndex(),
        icon: FileSearch,
    },
];

const schoolsAdminNavItems: NavItem[] = [
    {
        title: 'Schools',
        href: adminSchoolsIndex(),
        icon: Building2,
    },
];

const schoolAccessNavItems: NavItem[] = [
    {
        title: 'School access',
        href: adminSchoolAccessIndex(),
        icon: ShieldCheck,
    },
];

const currencyNavItems: NavItem[] = [
    {
        title: 'Currencies',
        href: adminCurrenciesIndex(),
        hideKey: 'administration.currencies',
        icon: Coins,
        roles: ['platform-admin'],
    },
];

export type WorkspaceId = 'payroll' | 'accounting';
export type HubWorkspace = WorkspaceId | 'administration';
export type HubSection = 'reports' | 'settings' | 'books';
export type WorkspacePermissions = Readonly<Record<string, boolean>>;

export interface WorkspaceLink extends NavItem {
    description: string;
}

export interface WorkspaceNavigation {
    id: WorkspaceId;
    title: string;
    description: string;
    icon: LucideIcon;
    /** First visible destination, also used when changing workspace. */
    href: NavItem['href'];
    items: WorkspaceLink[];
}

export interface WorkspaceHub {
    workspace: HubWorkspace;
    section: HubSection;
    title: string;
    description: string;
    groups: { title: string; items: WorkspaceLink[] }[];
}

const destinationKeys: Record<string, string> = {
    Employees: 'directory.employees',
    Preview: 'payroll.preview',
    'Payroll runs': 'payroll.runs',
    'Pay periods': 'payroll.pay-periods',
    'Payroll summary': 'payroll.payroll-summary',
    'Employee history': 'payroll.employee-history',
    'Contribution tables': 'payroll.contribution-tables',
    'Deduction types': 'payroll.deduction-types',
    Allowances: 'payroll.allowances',
    'Audit log': 'administration.audit-log',
    Schools: 'administration.schools',
    'School access': 'administration.school-access',
};

function destinationKey(item: NavItem): string {
    return item.hideKey ?? destinationKeys[item.title];
}

const descriptions: Record<string, string> = {
    Employees:
        'View employee profiles, pay details, allowances and deductions.',
    Preview: 'Check a payroll calculation before creating a payroll run.',
    'Payroll runs': 'Prepare, review and approve payroll for a pay period.',
    'Payroll summary':
        'Review earnings, deductions and net pay across payroll runs.',
    'Employee history': 'Follow an employee’s pay and deductions over time.',
    'Payroll tax report':
        'Review recorded taxable pay, employee and school-paid tax, and year-to-date totals.',
    'Accounting tax report':
        'Review posted output tax, input tax and net tax movement.',
    'Contribution tables':
        'Review the statutory rates used in payroll calculations.',
    'Deduction types': 'Set up the deductions available on employee profiles.',
    Allowances: 'Manage the allowance types available to employees.',
    'Pay periods': 'Set the dates and schedule for each payroll period.',
    Invoices: 'Create and track customer invoices and amounts due.',
    'Credit notes': 'Review credits and apply them to customer invoices.',
    'Recurring invoices': 'Manage the schedules that create repeat invoices.',
    Bills: 'Record supplier bills and track what the school owes.',
    Payments: 'Record money received and payments made.',
    Contacts: 'Find customers and suppliers, their balances and transactions.',
    'Chart of accounts':
        'Review the accounts that organize the school’s books.',
    Journal: 'Review and post journal entries to the general ledger.',
    'Accounting overview':
        'See income, expenses, balances and recent financial activity.',
    'Invoice summary':
        'Review invoicing activity, outstanding balances and collections.',
    'Credit note report':
        'Review credits issued, how much was applied and what is still unused.',
    'Contact statements':
        'Prepare a statement of customer or supplier transactions.',
    'Balance sheet':
        'Review assets, liabilities and equity at a selected date.',
    'Income statement': 'Compare income and expenses for a selected period.',
    'Trial balance':
        'Check debit and credit balances across all ledger accounts.',
    'General ledger':
        'Follow postings and running balances for ledger accounts.',
    'Journal report': 'Review journal postings over a selected period.',
    Organization: 'Update the school’s name, address and logo on documents.',
    'Document numbering':
        'Set the numbering formats used on accounting documents.',
    'Tax rates': 'Manage the tax rates applied to invoices and bills.',
    'Accounting periods':
        'Review accounting periods and control when books are open.',
    'Opening balances':
        'Record account balances when bringing existing books into the system.',
    'Opening items':
        'Record the invoices and bills behind opening receivables and payables.',
    'Payment gateways':
        'Configure the services used to accept online payments.',
    'Audit log': 'Review who changed records and when those changes happened.',
    Schools: 'Manage schools available to the platform.',
    'School access': 'Manage user roles and access within the current school.',
    Currencies: 'Add and enable two-decimal currencies for schools.',
};

function hasAnyRole(
    roles: readonly string[],
    allowed: readonly string[],
): boolean {
    return allowed.some((role) => roles.includes(role));
}

/** Role gates and hide keys retain the original sidebar rules exactly. */
function visibleLinks(
    items: NavItem[],
    roles: readonly string[],
    hidden: readonly string[],
    allowed: readonly string[],
    section?: string,
    permissions?: WorkspacePermissions,
): WorkspaceLink[] {
    if (
        (!permissions && !hasAnyRole(roles, allowed)) ||
        (section && hidden.includes(section))
    ) {
        return [];
    }

    return items
        .filter(
            (item) =>
                (permissions
                    ? permissions[destinationKey(item)] === true
                    : !item.roles || hasAnyRole(roles, item.roles)) &&
                (!item.hideKey || !hidden.includes(item.hideKey)),
        )
        .map((item) => ({
            ...item,
            description: descriptions[item.title] ?? '',
        }));
}

function accountingLinks(
    label: string,
    roles: readonly string[],
    hidden: readonly string[],
    permissions?: WorkspacePermissions,
): WorkspaceLink[] {
    return visibleLinks(
        accountingNavGroups.find((group) => group.label === label)?.items ?? [],
        roles,
        hidden,
        ACCOUNTING_ROLES,
        'accounting',
        permissions,
    );
}

/**
 * Catalog data for the hub page. Unsupported combinations return null;
 * supported but inaccessible/hidden hubs return no groups. The backend still
 * authorizes every destination independently of this presentational catalog.
 */
export function getWorkspaceHub(
    workspace: HubWorkspace,
    section: HubSection,
    roles: readonly string[],
    hidden: readonly string[] = [],
    permissions?: WorkspacePermissions,
): WorkspaceHub | null {
    const currencyLinks = visibleLinks(
        currencyNavItems,
        roles,
        hidden,
        ['platform-admin'],
        undefined,
        permissions,
    );
    const hub = (
        title: string,
        description: string,
        groups: WorkspaceHub['groups'],
    ): WorkspaceHub => ({
        workspace,
        section,
        title,
        description,
        groups: groups.filter((group) => group.items.length > 0),
    });

    if (workspace === 'payroll' && section === 'reports') {
        return hub(
            'Payroll reports',
            'Review payroll totals, recorded tax and employee pay history.',
            [
                {
                    title: 'Payroll and employees',
                    items: visibleLinks(
                        payrollNavItems.slice(2),
                        roles,
                        hidden,
                        PAYROLL_RUN_READ_ROLES,
                        'payroll',
                        permissions,
                    ),
                },
            ],
        );
    }

    if (workspace === 'payroll' && section === 'settings') {
        return hub(
            'Payroll settings',
            'Manage the rates and pay items used in payroll.',
            [
                {
                    title: 'Pay setup',
                    items: visibleLinks(
                        catalogNavItems.filter(
                            (item) => item.title !== 'Pay periods',
                        ),
                        roles,
                        hidden,
                        CATALOG_READ_ROLES,
                        'catalog',
                        permissions,
                    ),
                },
                { title: 'Shared settings', items: currencyLinks },
            ],
        );
    }

    if (workspace === 'accounting' && section === 'reports') {
        const reports = accountingLinks('Reports', roles, hidden, permissions);

        return hub(
            'Accounting reports',
            'Understand balances, financial results and contact activity.',
            [
                {
                    title: 'Invoices and contacts',
                    items: reports.filter((item) =>
                        [
                            'accounting.invoice-dashboard',
                            'accounting.credit-note-report',
                            'accounting.contact-statements',
                        ].includes(item.hideKey ?? ''),
                    ),
                },
                {
                    title: 'Financial statements',
                    items: reports.filter((item) =>
                        [
                            'accounting.balance-sheet',
                            'accounting.income-statement',
                            'accounting.trial-balance',
                        ].includes(item.hideKey ?? ''),
                    ),
                },
                {
                    title: 'Ledger reports',
                    items: reports.filter((item) =>
                        [
                            'accounting.general-ledger',
                            'accounting.journal-report',
                            'accounting.tax-report',
                        ].includes(item.hideKey ?? ''),
                    ),
                },
            ],
        );
    }

    if (workspace === 'accounting' && section === 'books') {
        return hub(
            'Books',
            'Manage ledger accounts, journals and opening records.',
            [
                {
                    title: 'Ledger',
                    items: accountingLinks('Books', roles, hidden, permissions),
                },
                {
                    title: 'Opening records',
                    items: accountingLinks(
                        'Settings',
                        roles,
                        hidden,
                        permissions,
                    ).filter((item) =>
                        [
                            'accounting.opening-balances',
                            'accounting.opening-items',
                        ].includes(item.hideKey ?? ''),
                    ),
                },
            ],
        );
    }

    if (workspace === 'accounting' && section === 'settings') {
        const settings = accountingLinks(
            'Settings',
            roles,
            hidden,
            permissions,
        );

        return hub(
            'Accounting settings',
            'Manage tax rates, accounting periods and document settings.',
            [
                {
                    title: 'Accounting setup',
                    items: settings.filter((item) =>
                        ['accounting.tax-rates', 'accounting.periods'].includes(
                            item.hideKey ?? '',
                        ),
                    ),
                },
                {
                    title: 'Documents and payments',
                    items: settings.filter((item) =>
                        [
                            'accounting.document-numbering',
                            'accounting.payment-gateways',
                        ].includes(item.hideKey ?? ''),
                    ),
                },
                { title: 'Shared settings', items: currencyLinks },
            ],
        );
    }

    if (workspace === 'administration' && section === 'settings') {
        return hub(
            'Administration settings',
            'Manage school details, access and activity records.',
            [
                {
                    title: 'School',
                    items: [
                        ...accountingLinks(
                            'Settings',
                            roles,
                            hidden,
                            permissions,
                        ).filter(
                            (item) =>
                                item.hideKey === 'accounting.organisation',
                        ),
                        ...visibleLinks(
                            schoolAccessNavItems,
                            roles,
                            hidden,
                            SCHOOL_ACCESS_ROLES,
                            undefined,
                            permissions,
                        ),
                        ...visibleLinks(
                            schoolsAdminNavItems,
                            roles,
                            hidden,
                            SCHOOLS_ADMIN_ROLES,
                            'tenants',
                            permissions,
                        ),
                    ],
                },
                {
                    title: 'Activity',
                    items: visibleLinks(
                        auditNavItems,
                        roles,
                        hidden,
                        AUDIT_ROLES,
                        'audit',
                        permissions,
                    ),
                },
                { title: 'Shared settings', items: currencyLinks },
            ],
        );
    }

    return null;
}

function hubLink(
    workspace: HubWorkspace,
    section: HubSection,
    title: string,
    icon: LucideIcon,
    roles: readonly string[],
    hidden: readonly string[],
    permissions?: WorkspacePermissions,
): WorkspaceLink[] {
    const hub = getWorkspaceHub(workspace, section, roles, hidden, permissions);

    return hub?.groups.length
        ? [
              {
                  title,
                  description: hub.description,
                  href: workspaceHubShow({ workspace, section }),
                  icon,
              },
          ]
        : [];
}

/** Available workspaces with direct links for everyday payroll and accounting tasks. */
export function getWorkspaceNavigation(
    roles: readonly string[],
    hidden: readonly string[] = [],
    permissions?: WorkspacePermissions,
): WorkspaceNavigation[] {
    const accountingOverview = accountingLinks(
        'Reports',
        roles,
        hidden,
        permissions,
    )
        .filter((item) => item.hideKey === 'accounting.dashboard')
        .map((item) => ({ ...item, title: 'Overview' }));
    const accountingItems = [
        ...accountingOverview,
        ...accountingLinks('Transactions', roles, hidden, permissions).filter(
            (item) =>
                [
                    'accounting.invoices',
                    'accounting.recurring-invoices',
                    'accounting.bills',
                    'accounting.payments',
                    'accounting.contacts',
                ].includes(item.hideKey ?? ''),
        ),
        ...hubLink(
            'accounting',
            'books',
            'Books',
            BookOpen,
            roles,
            hidden,
            permissions,
        ),
        ...hubLink(
            'accounting',
            'reports',
            'Reports',
            BarChart3,
            roles,
            hidden,
            permissions,
        ),
        ...hubLink(
            'accounting',
            'settings',
            'Accounting settings',
            Settings2,
            roles,
            hidden,
            permissions,
        ),
    ];
    const payrollItems = [
        {
            title: 'Overview',
            href: dashboard(),
            icon: LayoutGrid,
            description:
                'See payroll activity and the work that needs attention.',
        },
        ...visibleLinks(
            employeeNavItems,
            roles,
            hidden,
            EMPLOYEE_DIRECTORY_ROLES,
            'directory',
            permissions,
        ),
        ...visibleLinks(
            payrollNavItems.filter((item) => item.title === 'Payroll runs'),
            roles,
            hidden,
            PAYROLL_RUN_READ_ROLES,
            'payroll',
            permissions,
        ),
        ...visibleLinks(
            catalogNavItems.filter((item) => item.title === 'Pay periods'),
            roles,
            hidden,
            CATALOG_READ_ROLES,
            'catalog',
            permissions,
        ),
        ...hubLink(
            'payroll',
            'reports',
            'Reports',
            BarChart3,
            roles,
            hidden,
            permissions,
        ),
        ...hubLink(
            'payroll',
            'settings',
            'Payroll settings',
            Settings2,
            roles,
            hidden,
            permissions,
        ),
    ];
    const navigation: WorkspaceNavigation[] = [];

    if (
        payrollItems.length > 1 ||
        (!accountingItems.length && !hidden.includes('payroll'))
    ) {
        navigation.push({
            id: 'payroll',
            title: 'Payroll',
            description: 'Employees and pay runs',
            icon: Users,
            href: dashboard(),
            items: payrollItems,
        });
    }

    if (accountingItems.length) {
        navigation.push({
            id: 'accounting',
            title: 'Accounting',
            description: 'Invoices, payments and books',
            icon: BookOpen,
            href: accountingItems[0].href,
            items: accountingItems,
        });
    }

    return navigation;
}

export function getAdministrationNavigation(
    roles: readonly string[],
    hidden: readonly string[] = [],
    permissions?: WorkspacePermissions,
): WorkspaceLink[] {
    return hubLink(
        'administration',
        'settings',
        'Administration settings',
        Settings2,
        roles,
        hidden,
        permissions,
    );
}

/** Secondary invoice navigation reuses exactly the same permissions/hide keys. */
export function getInvoiceNavigation(
    roles: readonly string[],
    hidden: readonly string[] = [],
    permissions?: WorkspacePermissions,
): WorkspaceLink[] {
    return accountingLinks('Transactions', roles, hidden, permissions).filter(
        (item) =>
            [
                'accounting.invoices',
                'accounting.credit-notes',
                'accounting.recurring-invoices',
            ].includes(item.hideKey ?? ''),
    );
}

export function isWorkspaceDestinationVisible(
    key: string,
    roles: readonly string[],
    hidden: readonly string[] = [],
    permissions?: WorkspacePermissions,
): boolean {
    if (key === 'administration.currencies') {
        return (
            visibleLinks(
                currencyNavItems,
                roles,
                hidden,
                ['platform-admin'],
                undefined,
                permissions,
            ).length > 0
        );
    }

    if (key === 'payroll.preview') {
        return (
            visibleLinks(
                payrollNavItems.filter((item) => item.title === 'Preview'),
                roles,
                hidden,
                PAYROLL_RUN_READ_ROLES,
                'payroll',
                permissions,
            ).length > 0
        );
    }

    return accountingNavGroups.some((group) =>
        accountingLinks(group.label, roles, hidden, permissions).some(
            (item) => item.hideKey === key,
        ),
    );
}

function parseUrl(url: string): URL {
    return new URL(url, 'http://localhost');
}

function matchesPath(path: string, base: string): boolean {
    return path === base || path.startsWith(`${base}/`);
}

/** Explicit module routes win over a remembered choice; shared settings do not. */
export function getRouteWorkspace(url: string): WorkspaceId | null {
    const path = parseUrl(url).pathname;

    if (matchesPath(path, '/admin/workspaces/payroll')) {
        return 'payroll';
    }

    if (matchesPath(path, '/admin/workspaces/accounting')) {
        return 'accounting';
    }

    if (
        path === dashboard().url ||
        matchesPath(path, '/employees') ||
        matchesPath(path, '/payroll') ||
        matchesPath(path, '/admin/payroll-runs')
    ) {
        return 'payroll';
    }

    const payrollDestinations = [...payrollNavItems, ...catalogNavItems];

    if (
        payrollDestinations.some((item) =>
            matchesPath(path, parseUrl(toUrl(item.href)).pathname),
        )
    ) {
        return 'payroll';
    }

    const accountingDestinations = accountingNavGroups
        .flatMap((group) => group.items)
        .filter((item) => item.hideKey !== 'accounting.organisation');

    if (
        accountingDestinations.some((item) =>
            matchesPath(path, parseUrl(toUrl(item.href)).pathname),
        )
    ) {
        return 'accounting';
    }

    return null;
}

export function resolveWorkspace(
    url: string,
    preferred: WorkspaceId | null,
    availableIds: readonly WorkspaceId[],
): WorkspaceId | null {
    const routeWorkspace = getRouteWorkspace(url);

    if (routeWorkspace && availableIds.includes(routeWorkspace)) {
        return routeWorkspace;
    }

    if (preferred && availableIds.includes(preferred)) {
        return preferred;
    }

    return availableIds[0] ?? null;
}

/** Match detail pages and legacy report routes, including purchase invoices. */
export function isWorkspaceLinkActive(
    item: NavItem,
    url: string,
    workspace: WorkspaceId | null,
    purchaseInvoice = false,
): boolean {
    const current = parseUrl(url);
    const destination = parseUrl(toUrl(item.href));

    if (matchesPath(current.pathname, adminCurrenciesIndex().url)) {
        return (
            current.pathname === destination.pathname ||
            (workspace === 'payroll' && item.title === 'Payroll settings') ||
            (workspace === 'accounting' && item.title === 'Accounting settings')
        );
    }

    if (item.title === 'Overview') {
        return current.pathname === destination.pathname;
    }

    if (item.title === 'Invoices' || item.title === 'Bills') {
        if (matchesPath(current.pathname, '/admin/credit-notes')) {
            return item.title === 'Invoices';
        }

        return (
            matchesPath(current.pathname, destination.pathname) &&
            (current.searchParams.get('type') === 'purchase' ||
                purchaseInvoice) ===
                (item.title === 'Bills')
        );
    }

    if (
        item.title === 'Payroll runs' &&
        matchesPath(current.pathname, '/payroll/preview')
    ) {
        return true;
    }

    if (matchesPath(current.pathname, destination.pathname)) {
        return true;
    }

    const group = accountingNavGroups.find(
        (entry) => entry.label === item.title,
    );

    if (workspace === 'accounting' && group && item.title === 'Reports') {
        return group.items.some(
            (entry) =>
                entry.hideKey !== 'accounting.dashboard' &&
                matchesPath(
                    current.pathname,
                    parseUrl(toUrl(entry.href)).pathname,
                ),
        );
    }

    if (workspace === 'payroll' && item.title === 'Reports') {
        return payrollNavItems
            .slice(2)
            .some((entry) =>
                matchesPath(
                    current.pathname,
                    parseUrl(toUrl(entry.href)).pathname,
                ),
            );
    }

    const section: HubSection | null =
        item.title === 'Books'
            ? 'books'
            : item.title.endsWith('settings')
              ? 'settings'
              : null;
    const hubWorkspace =
        item.title === 'Administration settings' ? 'administration' : workspace;

    if (!section || !hubWorkspace) {
        return false;
    }

    return (
        getWorkspaceHub(hubWorkspace, section, ['platform-admin'])?.groups.some(
            (entry) =>
                entry.items.some((link) =>
                    matchesPath(
                        current.pathname,
                        parseUrl(toUrl(link.href)).pathname,
                    ),
                ),
        ) ?? false
    );
}

const preferenceEvent = 'workspace-preference-changed';
const memoryPreferences = new Map<string, WorkspaceId>();

function preferenceKey(userId: number, schoolId: number | null): string {
    return `workspace:user:${userId}:school:${schoolId ?? 'none'}`;
}

function isWorkspaceId(value: string | null): value is WorkspaceId {
    return value === 'payroll' || value === 'accounting';
}

/** Preferences are scoped to both identity and school; blocked storage is safe. */
export function readWorkspacePreference(
    userId: number,
    schoolId: number | null,
): WorkspaceId | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const key = preferenceKey(userId, schoolId);

    try {
        const value = window.localStorage.getItem(key);

        return isWorkspaceId(value) ? value : null;
    } catch {
        return memoryPreferences.get(key) ?? null;
    }
}

export function writeWorkspacePreference(
    userId: number,
    schoolId: number | null,
    workspace: WorkspaceId,
): void {
    if (typeof window === 'undefined') {
        return;
    }

    const previous = readWorkspacePreference(userId, schoolId);
    const key = preferenceKey(userId, schoolId);
    memoryPreferences.set(key, workspace);

    try {
        window.localStorage.setItem(key, workspace);
    } catch {
        // Private browsing and managed devices may disable local storage.
    }

    if (previous !== workspace) {
        window.dispatchEvent(new Event(preferenceEvent));
    }
}

/** Subscribe for both same-tab workspace switches and changes in another tab. */
export function subscribeWorkspacePreference(onChange: () => void): () => void {
    window.addEventListener(preferenceEvent, onChange);
    window.addEventListener('storage', onChange);

    return () => {
        window.removeEventListener(preferenceEvent, onChange);
        window.removeEventListener('storage', onChange);
    };
}
