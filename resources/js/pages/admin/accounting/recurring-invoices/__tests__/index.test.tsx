import { render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { expect, it, vi } from 'vitest';
import RecurringInvoiceIndex from '@/pages/admin/accounting/recurring-invoices';
import type { RecurringInvoiceIndexProps } from '@/types';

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
    usePage: () => ({
        props: {
            auth: { user: { roles: ['accountant'] } },
            sidebarHiddenSections: [],
        },
    }),
    router: { get: vi.fn(), delete: vi.fn() },
}));

const props: RecurringInvoiceIndexProps = {
    schedules: {
        data: [],
        current_page: 1,
        last_page: 1,
        per_page: 15,
        from: null,
        to: null,
        total: 0,
        links: [],
    },
    filters: { status: null },
    can: { create: true },
};

it('takes both new-schedule entry points to the dedicated recurring form', () => {
    render(<RecurringInvoiceIndex {...props} />);
    const links = screen.getAllByRole('link', {
        name: 'New recurring invoice',
    });
    expect(links).toHaveLength(2);
    links.forEach((link) =>
        expect(link).toHaveAttribute(
            'href',
            '/admin/recurring-invoices/create',
        ),
    );
    expect(screen.queryByText(/tick Repeat/)).not.toBeInTheDocument();
    expect(
        screen.getByText(/Your first invoice is saved as a draft now/),
    ).toBeInTheDocument();
});

it('does not show create entry points to a reader', () => {
    render(<RecurringInvoiceIndex {...props} can={{ create: false }} />);
    expect(
        screen.queryByRole('link', { name: 'New recurring invoice' }),
    ).not.toBeInTheDocument();
});
