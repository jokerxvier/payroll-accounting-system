import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import PaymentIndex from '@/pages/admin/accounting/payments/index';
import type { PaymentIndexProps, PaymentRow, Paginator } from '@/types';

/*
 * The register's totals and export menu (Phase 13a).
 *
 * The export link has to carry the filters the server applied: a file that
 * covered more or less than the list on screen is the one failure the client
 * named.
 */

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: React.ComponentProps<'a'>) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { get: vi.fn(), delete: vi.fn() },
    usePage: () => ({ props: { auth: { user: null } } }),
}));

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

function renderIndex(
    overrides: Partial<PaymentIndexProps> = {},
    total = 2,
): void {
    render(
        <PaymentIndex
            payments={
                {
                    data: [] as PaymentRow[],
                    current_page: 1,
                    last_page: 1,
                    per_page: 25,
                    total,
                } as unknown as Paginator<PaymentRow>
            }
            totals={[
                {
                    status: 'posted',
                    count: 40,
                    amount_centavos: 1_234_550,
                    unapplied_centavos: 20_000,
                },
                {
                    status: 'voided',
                    count: 1,
                    amount_centavos: 50_000,
                    unapplied_centavos: 0,
                },
            ]}
            pdfRowLimit={1000}
            filters={{
                type: 'receipt',
                search: 'OR 1&2',
                status: null,
                from: '2026-08-01',
                to: null,
            }}
            can={{ create: false }}
            {...overrides}
        />,
    );
}

/** Radix opens a menu on key or pointer down, not on click. */
function openExportMenu(): void {
    fireEvent.keyDown(screen.getByRole('button', { name: /export/i }), {
        key: 'Enter',
    });
}

describe('payment register', () => {
    it('shows each status on its own and never a combined figure', () => {
        renderIndex();

        const posted = screen.getByRole('region', { name: 'Total posted' });
        expect(within(posted).getByText(/40 payments/)).toBeInTheDocument();
        expect(within(posted).getByText(/12,345\.50/)).toBeInTheDocument();
        expect(within(posted).getByText(/200\.00/)).toBeInTheDocument();
        expect(
            within(
                screen.getByRole('region', { name: 'Total voided' }),
            ).getByText(/1 payment$/),
        ).toBeInTheDocument();
        expect(screen.queryByText(/12,845\.50/)).not.toBeInTheDocument();
    });

    it('exports with the filters the server applied', () => {
        renderIndex();
        openExportMenu();

        const link = screen.getByRole('menuitem', { name: /excel/i });
        const url = new URL(link.getAttribute('href')!, 'https://app.test');
        expect(url.pathname).toBe('/admin/payments/export');
        expect(Object.fromEntries(url.searchParams)).toEqual({
            type: 'receipt',
            search: 'OR 1&2',
            from: '2026-08-01',
            format: 'xlsx',
        });
        expect(
            screen.getByRole('menuitem', { name: /pdf/i }),
        ).toBeInTheDocument();
    });

    it('withholds PDF past the limit and says why', () => {
        renderIndex({}, 1001);
        expect(
            screen.getByText(/PDF export holds up to 1,000/),
        ).toBeInTheDocument();
        openExportMenu();
        expect(
            screen.queryByRole('menuitem', { name: /pdf/i }),
        ).not.toBeInTheDocument();
    });

    it('has nothing to export when nothing matches', () => {
        renderIndex({ totals: [] }, 0);
        expect(screen.getByRole('button', { name: /export/i })).toBeDisabled();
    });
});
