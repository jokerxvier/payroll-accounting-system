import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { toUrl } from '@/lib/utils';
import {
    getAdministrationNavigation,
    getInvoiceNavigation,
    getRouteWorkspace,
    getWorkspaceHub,
    getWorkspaceNavigation,
    isWorkspaceDestinationVisible,
    isWorkspaceLinkActive,
    readWorkspacePreference,
    resolveWorkspace,
    writeWorkspacePreference,
} from '@/lib/workspaces';

beforeEach(() => localStorage.clear());
afterEach(() => vi.restoreAllMocks());

const hubTitles = (
    workspace: Parameters<typeof getWorkspaceHub>[0],
    section: Parameters<typeof getWorkspaceHub>[1],
    roles: string[],
    hidden: string[] = [],
) =>
    getWorkspaceHub(workspace, section, roles, hidden)?.groups.flatMap(
        (group) => group.items.map((item) => item.title),
    );

describe('workspace authorization and catalog', () => {
    it.each([
        ['employee', ['payroll']],
        ['payroll-approver', ['payroll']],
        ['hr', ['payroll']],
        ['accountant', ['accounting']],
        ['auditor', ['payroll', 'accounting']],
        ['payroll-officer', ['payroll', 'accounting']],
        ['super-admin', ['payroll', 'accounting']],
        ['platform-admin', ['payroll', 'accounting']],
    ])('preserves available modules for %s', (role, expected) => {
        expect(getWorkspaceNavigation([role]).map((item) => item.id)).toEqual(
            expected,
        );
    });

    it('preserves the exact payroll maker and approver gates', () => {
        const payroll = getWorkspaceNavigation([
            'employee',
            'payroll-approver',
        ])[0];
        expect(payroll.items.map((item) => item.title)).toEqual([
            'Overview',
            'Payroll runs',
        ]);
        expect(hubTitles('payroll', 'reports', ['payroll-approver'])).toEqual(
            [],
        );
        expect(hubTitles('payroll', 'settings', ['payroll-approver'])).toEqual(
            [],
        );
        expect(
            isWorkspaceDestinationVisible('payroll.preview', [
                'payroll-approver',
            ]),
        ).toBe(false);
        expect(isWorkspaceDestinationVisible('payroll.preview', ['hr'])).toBe(
            true,
        );
        expect(
            isWorkspaceDestinationVisible(
                'payroll.preview',
                ['hr'],
                ['payroll'],
            ),
        ).toBe(false);
    });

    it('keeps tax reports in their report hubs with matching role and permission gates', () => {
        expect(hubTitles('payroll', 'reports', ['hr'])).toContain(
            'Payroll tax report',
        );
        expect(hubTitles('payroll', 'reports', ['auditor'])).not.toContain(
            'Payroll tax report',
        );
        expect(hubTitles('accounting', 'reports', ['auditor'])).toContain(
            'Accounting tax report',
        );
        expect(hubTitles('accounting', 'reports', ['hr'])).not.toContain(
            'Accounting tax report',
        );

        for (const workspace of ['payroll', 'accounting'] as const) {
            const key = `${workspace}.tax-report`;
            const title =
                workspace === 'payroll'
                    ? 'Payroll tax report'
                    : 'Accounting tax report';
            const titles = (
                permissions: Record<string, boolean>,
                hidden: string[] = [],
            ) =>
                getWorkspaceHub(
                    workspace,
                    'reports',
                    ['platform-admin'],
                    hidden,
                    permissions,
                )?.groups.flatMap((group) =>
                    group.items.map((item) => item.title),
                );
            expect(titles({ [key]: true })).toEqual([title]);
            expect(titles({ [key]: false })).toEqual([]);
            expect(titles({})).toEqual([]);
            expect(titles({ [key]: true }, [key])).toEqual([]);
            const navigation = getWorkspaceNavigation(['platform-admin']).find(
                (item) => item.id === workspace,
            )!;
            expect(navigation.items.map((item) => item.title)).not.toContain(
                title,
            );
            expect(
                navigation.items
                    .filter((item) =>
                        isWorkspaceLinkActive(
                            item,
                            `/admin/reports/${workspace}-tax`,
                            workspace,
                        ),
                    )
                    .map((item) => item.title),
            ).toEqual(['Reports']);
        }
    });

    it('keeps narrower accounting settings and opening balances out of read-only roles', () => {
        for (const role of ['auditor', 'payroll-officer']) {
            expect(hubTitles('accounting', 'books', [role])).toEqual([
                'Chart of accounts',
                'Journal',
            ]);
            expect(hubTitles('accounting', 'settings', [role])).toEqual([
                'Tax rates',
                'Accounting periods',
            ]);
        }

        expect(hubTitles('accounting', 'books', ['accountant'])).toContain(
            'Opening items',
        );
        expect(
            hubTitles('accounting', 'settings', ['accountant']),
        ).not.toContain('Payment gateways');
        expect(hubTitles('accounting', 'settings', ['super-admin'])).toContain(
            'Payment gateways',
        );
    });

    it('keeps shared administration roles and original hides intact', () => {
        expect(hubTitles('administration', 'settings', ['auditor'])).toEqual([
            'Audit log',
        ]);
        expect(
            hubTitles('administration', 'settings', ['super-admin']),
        ).toEqual(['Organization', 'School access', 'Audit log']);
        expect(
            hubTitles('administration', 'settings', ['platform-admin']),
        ).toContain('Schools');
        expect(
            hubTitles(
                'administration',
                'settings',
                ['platform-admin'],
                ['accounting', 'audit', 'tenants'],
            ),
        ).toEqual(['School access', 'Currencies']);
        expect(getAdministrationNavigation(['payroll-officer'])).toEqual([]);
    });

    it('enforces provided permission maps without leaking through roles or missing keys', () => {
        const permissions = {
            'accounting.contact-statements': true,
            'administration.school-access': false,
        };
        const hubs = getWorkspaceHub(
            'accounting',
            'reports',
            ['platform-admin'],
            [],
            permissions,
        );
        expect(
            hubs?.groups.flatMap((group) =>
                group.items.map((item) => item.title),
            ),
        ).toEqual(['Contact statements']);
        expect(
            getAdministrationNavigation(['platform-admin'], [], permissions),
        ).toEqual([]);
        expect(
            getInvoiceNavigation(['platform-admin'], [], permissions),
        ).toEqual([]);
        expect(
            isWorkspaceDestinationVisible(
                'payroll.preview',
                ['platform-admin'],
                [],
                permissions,
            ),
        ).toBe(false);
        expect(
            getWorkspaceHub('accounting', 'reports', [], [], permissions)
                ?.groups,
        ).toHaveLength(1);
    });

    it('offers shared currency settings in every settings hub only with its own permission', () => {
        for (const workspace of [
            'payroll',
            'accounting',
            'administration',
        ] as const) {
            const titles = (permissions: Record<string, boolean>) =>
                getWorkspaceHub(
                    workspace,
                    'settings',
                    ['platform-admin'],
                    [],
                    permissions,
                )?.groups.flatMap((group) =>
                    group.items.map((item) => item.title),
                );
            expect(titles({ 'administration.currencies': true })).toEqual([
                'Currencies',
            ]);
            expect(titles({ 'administration.currencies': false })).toEqual([]);
            expect(titles({})).toEqual([]);
            expect(
                hubTitles(workspace, 'settings', ['super-admin']),
            ).not.toContain('Currencies');
            expect(
                hubTitles(
                    workspace,
                    'settings',
                    ['platform-admin'],
                    ['administration.currencies'],
                ),
            ).not.toContain('Currencies');
        }

        expect(
            isWorkspaceDestinationVisible('administration.currencies', [], [], {
                'administration.currencies': true,
            }),
        ).toBe(true);
    });

    it('removes hidden group and item destinations before choosing a safe home', () => {
        const nav = getWorkspaceNavigation(
            ['accountant'],
            [
                'accounting.dashboard',
                'accounting.bills',
                'accounting.contact-statements',
            ],
        );
        expect(nav).toHaveLength(1);
        expect(toUrl(nav[0].href)).toBe('/admin/invoices');
        expect(nav[0].items.map((item) => item.title)).not.toContain(
            'Overview',
        );
        expect(nav[0].items.map((item) => item.title)).not.toContain('Bills');
        expect(
            hubTitles(
                'accounting',
                'reports',
                ['accountant'],
                ['accounting.contact-statements'],
            ),
        ).not.toContain('Contact statements');
        expect(
            getWorkspaceNavigation(['super-admin'], ['accounting']).map(
                (item) => item.id,
            ),
        ).toEqual(['payroll']);
    });

    it('keeps invoice children reachable while respecting each existing hide key', () => {
        expect(
            getInvoiceNavigation(['auditor']).map((item) => item.title),
        ).toEqual(['Invoices', 'Credit notes', 'Recurring invoices']);
        expect(
            getInvoiceNavigation(['auditor'], ['accounting.credit-notes']).map(
                (item) => item.title,
            ),
        ).toEqual(['Invoices', 'Recurring invoices']);
        expect(getInvoiceNavigation(['auditor'], ['accounting'])).toEqual([]);
    });

    it('keeps ordinary employees on their existing dashboard but does not ignore hidden modules', () => {
        expect(toUrl(getWorkspaceNavigation(['employee'])[0].href)).toBe(
            '/dashboard',
        );
        expect(
            getWorkspaceNavigation(['employee'], ['payroll', 'accounting']),
        ).toEqual([]);
        expect(
            resolveWorkspace('/settings/profile', 'accounting', []),
        ).toBeNull();
    });
});

describe('route-aware workspace selection', () => {
    it.each([
        ['/dashboard', 'payroll'],
        ['/employees/42', 'payroll'],
        ['/payroll/preview', 'payroll'],
        ['/admin/payroll-runs/1', 'payroll'],
        ['/admin/pay-periods', 'payroll'],
        ['/admin/reports/payroll-summary?period_id=4', 'payroll'],
        ['/admin/reports/employee-history?employee_id=5', 'payroll'],
        ['/admin/reports/payroll-tax?from=2026-11-01', 'payroll'],
        ['/admin/workspaces/payroll/settings', 'payroll'],
        ['/admin/reports/accounting-dashboard', 'accounting'],
        ['/admin/reports/general-ledger?account_id=4', 'accounting'],
        ['/admin/reports/contact-statements?type=supplier', 'accounting'],
        ['/admin/reports/accounting-tax/export?format=pdf', 'accounting'],
        ['/admin/invoices?type=purchase', 'accounting'],
        ['/admin/invoices/4', 'accounting'],
        ['/admin/recurring-invoices/7', 'accounting'],
        ['/admin/contacts/4', 'accounting'],
        ['/admin/opening-items', 'accounting'],
        ['/admin/workspaces/accounting/books', 'accounting'],
        ['/settings/profile', null],
        ['/admin/organization', null],
        ['/admin/audit-logs', null],
        ['/admin/school-access', null],
        ['/admin/currencies', null],
        ['/admin/workspaces/administration/settings', null],
    ])('maps %s to its workspace', (url, workspace) => {
        expect(getRouteWorkspace(url)).toBe(workspace);
    });

    it('prioritizes the route, then the permitted preference, then a safe fallback', () => {
        expect(
            resolveWorkspace('/admin/invoices', 'payroll', [
                'payroll',
                'accounting',
            ]),
        ).toBe('accounting');
        expect(
            resolveWorkspace('/dashboard', 'accounting', [
                'payroll',
                'accounting',
            ]),
        ).toBe('payroll');
        expect(
            resolveWorkspace('/settings/profile', 'accounting', [
                'payroll',
                'accounting',
            ]),
        ).toBe('accounting');
        expect(
            resolveWorkspace('/settings/profile', 'accounting', ['payroll']),
        ).toBe('payroll');
    });

    it.each(['payroll', 'accounting'] as const)(
        'keeps the %s workspace and its settings highlighted on Currencies',
        (workspace) => {
            expect(
                resolveWorkspace('/admin/currencies', workspace, [
                    'payroll',
                    'accounting',
                ]),
            ).toBe(workspace);
            const navigation = getWorkspaceNavigation(['platform-admin']).find(
                (item) => item.id === workspace,
            )!;
            expect(
                navigation.items
                    .filter((item) =>
                        isWorkspaceLinkActive(
                            item,
                            '/admin/currencies',
                            workspace,
                        ),
                    )
                    .map((item) => item.title),
            ).toEqual([
                workspace === 'payroll'
                    ? 'Payroll settings'
                    : 'Accounting settings',
            ]);
            expect(
                getAdministrationNavigation(['platform-admin']).some((item) =>
                    isWorkspaceLinkActive(item, '/admin/currencies', workspace),
                ),
            ).toBe(false);
        },
    );

    it('distinguishes invoice and bill filters without highlighting the overview', () => {
        const items = getWorkspaceNavigation(['accountant'])[0].items;
        const active = (url: string) =>
            items
                .filter((item) =>
                    isWorkspaceLinkActive(item, url, 'accounting'),
                )
                .map((item) => item.title);
        expect(active('/admin/invoices?type=purchase')).toEqual(['Bills']);
        expect(active('/admin/invoices?type=sales')).toEqual(['Invoices']);
        expect(active('/admin/recurring-invoices/2')).toEqual([
            'Recurring invoices',
        ]);
        expect(active('/admin/recurring-invoices/create')).toEqual([
            'Recurring invoices',
        ]);
        expect(active('/admin/recurring-invoices')).toEqual([
            'Recurring invoices',
        ]);
        expect(active('/admin/reports/trial-balance')).toEqual(['Reports']);
        expect(active('/admin/opening-balances')).toEqual(['Books']);
        expect(active('/admin/tax-rates')).toEqual(['Accounting settings']);
    });
});

it('keeps recurring invoice navigation governed by its own permission and hide setting', () => {
    const links = (
        permissions: Record<string, boolean>,
        hidden: string[] = [],
    ) =>
        getWorkspaceNavigation(['platform-admin'], hidden, permissions).flatMap(
            (workspace) => workspace.items.map((item) => item.title),
        );
    expect(
        links({
            'accounting.invoices': true,
            'accounting.recurring-invoices': false,
        }),
    ).toContain('Invoices');
    expect(
        links({
            'accounting.invoices': true,
            'accounting.recurring-invoices': false,
        }),
    ).not.toContain('Recurring invoices');
    expect(links({ 'accounting.recurring-invoices': true })).toContain(
        'Recurring invoices',
    );
    expect(links({ 'accounting.recurring-invoices': true })).not.toContain(
        'Invoices',
    );
    expect(
        links({ 'accounting.recurring-invoices': true }, [
            'accounting.recurring-invoices',
        ]),
    ).not.toContain('Recurring invoices');
});

describe('workspace preference storage', () => {
    it('isolates each user and school and ignores invalid stored values', () => {
        writeWorkspacePreference(1, 10, 'accounting');
        writeWorkspacePreference(1, 20, 'payroll');
        expect(readWorkspacePreference(1, 10)).toBe('accounting');
        expect(readWorkspacePreference(1, 20)).toBe('payroll');
        expect(readWorkspacePreference(2, 10)).toBeNull();
        expect(readWorkspacePreference(1, null)).toBeNull();
        localStorage.setItem('workspace:user:1:school:10', 'bad-value');
        expect(readWorkspacePreference(1, 10)).toBeNull();
    });

    it('works for the current session when storage is blocked', () => {
        vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new Error('Blocked');
        });
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new Error('Blocked');
        });
        expect(() =>
            writeWorkspacePreference(99, 10, 'accounting'),
        ).not.toThrow();
        expect(readWorkspacePreference(99, 10)).toBe('accounting');
        expect(readWorkspacePreference(99, 20)).toBeNull();
    });
});
