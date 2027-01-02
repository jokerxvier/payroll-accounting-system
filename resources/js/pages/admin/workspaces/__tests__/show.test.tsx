import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { beforeEach, expect, it, vi } from 'vitest';
import { getWorkspaceHub } from '@/lib/workspaces';
import WorkspaceHubPage from '@/pages/admin/workspaces/show';

const page = vi.hoisted(() => ({
    props: {
        auth: { user: { roles: ['super-admin'] as string[] } },
        sidebarHiddenSections: [] as string[],
        workspacePermissions: undefined as Record<string, boolean> | undefined,
    },
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        ...props
    }: Omit<ComponentProps<'a'>, 'href'> & {
        href: string | { url: string };
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
    usePage: () => page,
}));

beforeEach(() => {
    page.props.auth.user.roles = ['super-admin'];
    page.props.sidebarHiddenSections = [];
    page.props.workspacePermissions = undefined;
});

it('gives payroll makers the existing payroll report destinations', () => {
    page.props.auth.user.roles = ['hr'];
    render(<WorkspaceHubPage workspace="payroll" section="reports" />);

    expect(
        screen.getByRole('heading', { level: 1, name: 'Payroll reports' }),
    ).toBeInTheDocument();
    expect(
        screen.getByRole('link', { name: 'Payroll summary' }),
    ).toHaveAttribute('href', '/admin/reports/payroll-summary');
    expect(
        screen.getByRole('link', { name: 'Employee history' }),
    ).toHaveAttribute('href', '/admin/reports/employee-history');
    expect(
        screen.getByRole('link', { name: 'Payroll tax report' }),
    ).toHaveAttribute('href', '/admin/reports/payroll-tax');
    expect(
        screen.queryByRole('link', { name: 'Contact statements' }),
    ).not.toBeInTheDocument();
});

it('does not expose maker reports to a dedicated payroll approver', () => {
    page.props.auth.user.roles = ['employee', 'payroll-approver'];
    render(<WorkspaceHubPage workspace="payroll" section="reports" />);

    expect(screen.queryAllByRole('link')).toHaveLength(0);
    expect(screen.getByText('No options available')).toBeInTheDocument();
    expect(screen.queryByRole('searchbox')).not.toBeInTheDocument();
});

it('keeps payroll setup separate from accounting reports for HR', () => {
    page.props.auth.user.roles = ['hr'];
    const { rerender } = render(
        <WorkspaceHubPage workspace="payroll" section="settings" />,
    );

    for (const name of [
        'Contribution tables',
        'Deduction types',
        'Allowances',
    ]) {
        expect(screen.getByRole('link', { name })).toBeInTheDocument();
    }

    rerender(<WorkspaceHubPage workspace="accounting" section="reports" />);
    expect(screen.queryAllByRole('link')).toHaveLength(0);
    expect(screen.getByText('No options available')).toBeInTheDocument();
});

it('preserves the accounting report links for an auditor', () => {
    page.props.auth.user.roles = ['auditor'];
    render(<WorkspaceHubPage workspace="accounting" section="reports" />);

    for (const name of [
        'Invoice summary',
        'Contact statements',
        'Balance sheet',
        'Income statement',
        'Trial balance',
        'General ledger',
        'Journal report',
        'Accounting tax report',
        'Credit note report',
    ]) {
        expect(screen.getByRole('link', { name })).toBeInTheDocument();
    }

    expect(
        screen.getByRole('link', { name: 'Contact statements' }),
    ).toHaveAttribute('href', '/admin/reports/contact-statements');
});

it('honours hidden accounting destinations before searching', () => {
    page.props.sidebarHiddenSections = [
        'accounting.contact-statements',
        'accounting.balance-sheet',
    ];
    render(<WorkspaceHubPage workspace="accounting" section="reports" />);

    expect(
        screen.queryByRole('link', { name: 'Balance sheet' }),
    ).not.toBeInTheDocument();
    fireEvent.change(screen.getByRole('searchbox'), {
        target: { value: 'contact' },
    });
    expect(
        screen.queryByRole('link', { name: 'Contact statements' }),
    ).not.toBeInTheDocument();
});

it('uses server permissions when they restrict the role-based destinations', () => {
    page.props.workspacePermissions = {
        'accounting.contact-statements': true,
    };
    render(<WorkspaceHubPage workspace="accounting" section="reports" />);

    expect(screen.getAllByRole('link')).toHaveLength(1);
    expect(
        screen.getByRole('link', { name: 'Contact statements' }),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Trial balance' }),
    ).not.toBeInTheDocument();
});

it('searches report descriptions and category names as well as titles', () => {
    render(<WorkspaceHubPage workspace="accounting" section="reports" />);

    fireEvent.change(screen.getByRole('searchbox'), {
        target: { value: 'liabilities equity' },
    });
    expect(screen.getAllByRole('link')).toHaveLength(1);
    expect(
        screen.getByRole('link', { name: 'Balance sheet' }),
    ).toHaveAccessibleDescription(
        'Review assets, liabilities and equity at a selected date.',
    );
    fireEvent.change(screen.getByRole('searchbox'), {
        target: { value: 'financial statements' },
    });
    expect(
        screen.getByRole('link', { name: 'Income statement' }),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Contact statements' }),
    ).not.toBeInTheDocument();
});

it('searches case-insensitively and resets a no-result search with keyboard focus', () => {
    render(<WorkspaceHubPage workspace="accounting" section="reports" />);

    const search = screen.getByRole('searchbox', { name: 'Search reports' });
    fireEvent.change(search, { target: { value: '  CONTACT STATEMENTS  ' } });
    expect(
        screen.getByRole('link', { name: 'Contact statements' }),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Trial balance' }),
    ).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('1 match');

    fireEvent.change(search, { target: { value: 'not-a-report' } });
    expect(screen.getByText('No matches found')).toBeInTheDocument();
    expect(screen.queryAllByRole('link')).toHaveLength(0);
    fireEvent.click(screen.getByRole('button', { name: 'Reset filters' }));
    expect(search).toHaveValue('');
    expect(search).toHaveFocus();
    expect(
        screen.getByRole('link', { name: 'Trial balance' }),
    ).toBeInTheDocument();
});

it('filters by category and clears both search and category together', () => {
    const hub = getWorkspaceHub('accounting', 'reports', ['super-admin'])!;
    const category = hub.groups[0];
    render(<WorkspaceHubPage workspace="accounting" section="reports" />);

    fireEvent.keyDown(screen.getByRole('combobox', { name: 'Category' }), {
        key: 'Enter',
    });
    fireEvent.click(screen.getByRole('option', { name: category.title }));
    expect(screen.getAllByRole('link')).toHaveLength(category.items.length);
    fireEvent.change(screen.getByRole('searchbox'), {
        target: { value: category.items[0].title },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Clear filters' }));
    expect(screen.getByRole('searchbox')).toHaveValue('');
    expect(
        screen.getByRole('combobox', { name: 'Category' }),
    ).toHaveTextContent('All categories');
    expect(screen.getAllByRole('link')).toHaveLength(
        hub.groups.reduce((count, group) => count + group.items.length, 0),
    );
});

it('clears the current search when moving to another hub', () => {
    const { rerender } = render(
        <WorkspaceHubPage workspace="accounting" section="reports" />,
    );
    fireEvent.change(screen.getByRole('searchbox'), {
        target: { value: 'income' },
    });
    rerender(<WorkspaceHubPage workspace="payroll" section="reports" />);

    expect(screen.getByRole('searchbox')).toHaveValue('');
    expect(
        screen.getByRole('link', { name: 'Payroll summary' }),
    ).toBeInTheDocument();
});

it('limits accounting setup and books links to each role', () => {
    page.props.auth.user.roles = ['payroll-officer'];
    const { rerender } = render(
        <WorkspaceHubPage workspace="accounting" section="settings" />,
    );
    expect(screen.getByRole('link', { name: 'Tax rates' })).toBeInTheDocument();
    expect(
        screen.getByRole('link', { name: 'Accounting periods' }),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Payment gateways' }),
    ).not.toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Opening balances' }),
    ).not.toBeInTheDocument();

    rerender(<WorkspaceHubPage workspace="accounting" section="books" />);
    expect(
        screen.getByRole('link', { name: 'Chart of accounts' }),
    ).toHaveAttribute('href', '/admin/chart-of-accounts');
    expect(screen.getByRole('link', { name: 'Journal' })).toHaveAttribute(
        'href',
        '/admin/journal-entries',
    );
});

it('shows shared administration tools with the existing role restrictions', () => {
    const { rerender } = render(
        <WorkspaceHubPage workspace="administration" section="settings" />,
    );

    for (const name of ['Organization', 'School access', 'Audit log']) {
        expect(screen.getByRole('link', { name })).toBeInTheDocument();
    }

    expect(screen.getByRole('link', { name: 'Organization' })).toHaveAttribute(
        'href',
        '/admin/organization',
    );

    expect(
        screen.queryByRole('link', { name: 'Schools' }),
    ).not.toBeInTheDocument();

    page.props.auth.user.roles = ['platform-admin'];
    rerender(
        <WorkspaceHubPage workspace="administration" section="settings" />,
    );
    expect(screen.getByRole('link', { name: 'Schools' })).toHaveAttribute(
        'href',
        '/admin/schools',
    );
});

it('shows a useful empty state when a whole section is hidden', () => {
    page.props.sidebarHiddenSections = ['accounting'];
    render(<WorkspaceHubPage workspace="accounting" section="reports" />);

    expect(screen.getByText('No options available')).toBeInTheDocument();
    expect(screen.queryAllByRole('link')).toHaveLength(0);
});

it('handles unsupported workspace sections without offering unrelated links', () => {
    render(<WorkspaceHubPage workspace="payroll" section="books" />);

    expect(screen.getByText('This page is unavailable')).toBeInTheDocument();
    expect(screen.queryAllByRole('link')).toHaveLength(0);
});
