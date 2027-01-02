import { router } from '@inertiajs/react';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import CreditNoteReport from '@/pages/admin/accounting/reports/credit-notes';
import type { CreditNoteReportProps } from '@/types/credit-note';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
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
    router: { get: vi.fn() },
    usePage: () => ({ props: { auth: { user: null } } }),
}));

function renderReport(
    overrides: Partial<CreditNoteReportProps> = {},
    total = 2,
): void {
    render(
        <CreditNoteReport
            rows={
                {
                    data: [
                        {
                            id: 7,
                            number: 'CN-2026-0007',
                            issue_date: '2026-08-15',
                            customer: 'Sample Customer',
                            invoice_id: 3,
                            invoice_number: 'INV-3',
                            reason: 'Withdrawn subject',
                            status: 'approved',
                            net_centavos: 100_000,
                            tax_centavos: 12_000,
                            total_centavos: 112_000,
                            applied_centavos: 40_000,
                            unapplied_centavos: 72_000,
                        },
                    ],
                    current_page: 1,
                    last_page: 1,
                    per_page: 25,
                    total,
                } as unknown as CreditNoteReportProps['rows']
            }
            totals={[
                {
                    status: 'approved',
                    count: 40,
                    net_centavos: 200_000,
                    tax_centavos: 24_000,
                    total_centavos: 224_000,
                    applied_centavos: 50_000,
                    unapplied_centavos: 174_000,
                },
            ]}
            filters={{
                from: '2026-08-01',
                to: null,
                contact_id: 4,
                status: null,
            }}
            currency="AED"
            pdfRowLimit={200}
            customers={[{ id: 4, name: 'Sample Customer' }]}
            {...overrides}
        />,
    );
}

/** Radix opens a menu on key or pointer down, not on click. */
function openExport(): void {
    fireEvent.keyDown(screen.getByRole('button', { name: 'Export' }), {
        key: 'Enter',
    });
}

describe('credit note report', () => {
    beforeEach(() => vi.mocked(router.get).mockClear());

    it('totals the whole filtered report, in the school currency', () => {
        renderReport();
        const totals = within(
            screen.getByRole('table', { name: 'Totals by status' }),
        );

        expect(totals.getByText('Issued')).toBeInTheDocument();
        expect(totals.getByText('40')).toBeInTheDocument();
        expect(totals.getByText(/AED\s*1,740\.00/)).toBeInTheDocument();
    });

    it('links each credit to its document and original invoice', () => {
        renderReport();

        expect(
            screen.getByRole('link', { name: 'CN-2026-0007' }),
        ).toHaveAttribute('href', '/admin/credit-notes/7');
        expect(screen.getByRole('link', { name: 'INV-3' })).toHaveAttribute(
            'href',
            '/admin/invoices/3',
        );
    });

    it('exports with the filters the server applied', () => {
        renderReport();
        openExport();

        expect(screen.getByRole('menuitem', { name: /PDF/ })).toHaveAttribute(
            'href',
            '/admin/reports/credit-notes/export?from=2026-08-01&contact_id=4&format=pdf',
        );
    });

    it('drops the PDF option past the row limit and says why', () => {
        renderReport({}, 201);
        openExport();

        expect(screen.queryByRole('menuitem', { name: /PDF/ })).toBeNull();
        expect(
            screen.getByText(/PDF export holds up to 200/),
        ).toBeInTheDocument();
    });

    it('clears every filter at once', () => {
        renderReport();
        fireEvent.click(screen.getByRole('button', { name: 'Clear filters' }));

        expect(router.get).toHaveBeenCalledWith(
            '/admin/reports/credit-notes',
            {},
            expect.anything(),
        );
    });

    it('tells a new school how to create a credit note', () => {
        renderReport(
            {
                rows: {
                    data: [],
                    current_page: 1,
                    last_page: 1,
                    per_page: 25,
                    total: 0,
                } as unknown as CreditNoteReportProps['rows'],
                totals: [],
                filters: {
                    from: null,
                    to: null,
                    contact_id: null,
                    status: null,
                },
            },
            0,
        );

        expect(screen.getByText('No credit notes yet')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Export' })).toBeDisabled();
    });
});
