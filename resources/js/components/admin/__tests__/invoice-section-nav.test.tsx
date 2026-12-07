import { render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import { InvoiceSectionNav } from '@/components/admin/invoice-section-nav';

const { page } = vi.hoisted(() => ({
    page: {
        props: {
            auth: { user: { roles: ['accountant'] } },
            sidebarHiddenSections: [] as string[],
            workspacePermissions: undefined as
                | Record<string, boolean>
                | undefined,
        },
    },
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => page,
    Link: ({
        href,
        children,
        ...rest
    }: Omit<React.ComponentProps<'a'>, 'href'> & {
        href: string | { url: string };
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...rest}>
            {children}
        </a>
    ),
}));

beforeEach(() => {
    page.props.auth.user.roles = ['accountant'];
    page.props.sidebarHiddenSections = [];
    page.props.workspacePermissions = undefined;
});

it('makes invoices recurring invoices and credits reachable through real links', () => {
    render(<InvoiceSectionNav active="credit-notes" />);

    expect(screen.getByRole('link', { name: 'Invoices' })).toHaveAttribute(
        'href',
        '/admin/invoices',
    );
    expect(
        screen.getByRole('link', { name: 'Recurring invoices' }),
    ).toHaveAttribute('href', '/admin/recurring-invoices');
    expect(screen.getByRole('link', { name: 'Credit notes' })).toHaveAttribute(
        'aria-current',
        'page',
    );
});

it('honours hidden destinations', () => {
    page.props.sidebarHiddenSections = ['accounting.recurring-invoices'];
    render(<InvoiceSectionNav active="invoices" />);

    expect(
        screen.queryByRole('link', { name: 'Recurring invoices' }),
    ).not.toBeInTheDocument();
});

it('uses server permission decisions when supplied', () => {
    page.props.workspacePermissions = { 'accounting.invoices': true };
    render(<InvoiceSectionNav active="invoices" />);

    expect(screen.getAllByRole('link')).toHaveLength(1);
    expect(
        screen.queryByRole('link', { name: 'Credit notes' }),
    ).not.toBeInTheDocument();
});

it('does not render accounting navigation for an employee', () => {
    page.props.auth.user.roles = ['employee'];
    render(<InvoiceSectionNav active="invoices" />);

    expect(screen.queryByRole('navigation')).not.toBeInTheDocument();
});
