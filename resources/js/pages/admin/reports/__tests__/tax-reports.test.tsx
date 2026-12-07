import { fireEvent, render, screen, within } from '@testing-library/react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AccountingTaxReport from '@/pages/admin/accounting/reports/tax';
import PayrollTaxReport from '@/pages/admin/reports/payroll-tax';
import type { Paginator } from '@/types/pagination';
import type {
    AccountingTaxReportProps,
    PayrollTaxReportProps,
    PayrollTaxTotals,
} from '@/types/tax-report';

const formGet = vi.fn();
const routerGet = vi.fn();
const formState = { errors: {} as Record<string, string>, processing: false };

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        ...rest
    }: Omit<ComponentProps<'a'>, 'href'> & {
        href: string | { url: string };
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...rest}>
            {children}
        </a>
    ),
    router: { get: (...args: unknown[]) => routerGet(...args) },
    useForm: (initial: Record<string, unknown>) => {
        const [data, setData] = useState(initial);

        return {
            data,
            setData: (key: string, value: unknown) =>
                setData((current) => ({ ...current, [key]: value })),
            get: (url: string, options: unknown) => formGet(url, data, options),
            ...formState,
        };
    },
}));

vi.mock('@/components/ui/date-picker', () => ({
    DatePicker: ({
        id,
        value,
        onChange,
        disabled,
    }: {
        id: string;
        value: string;
        onChange: (value: string) => void;
        disabled: boolean;
    }) => (
        <input
            id={id}
            value={value}
            disabled={disabled}
            onChange={(event) => onChange(event.target.value)}
        />
    ),
}));

vi.mock('@/components/admin/report-export-menu', () => ({
    ReportExportMenu: ({ baseUrl }: { baseUrl: string }) => (
        <a href={baseUrl}>Export report</a>
    ),
}));

function paginator<T>(
    data: T[],
    overrides: Partial<Paginator<T>> = {},
): Paginator<T> {
    return {
        data,
        current_page: 1,
        from: data.length ? 1 : null,
        to: data.length || null,
        last_page: 1,
        per_page: 25,
        total: data.length,
        links: [],
        ...overrides,
    };
}

const accounting: AccountingTaxReportProps = {
    filters: { from: '2026-11-01', to: '2026-11-30', per_page: 25 },
    report: {
        currency: 'AED',
        from: '2026-11-01',
        to: '2026-11-30',
        totals: {
            output_tax_centavos: -12550,
            input_tax_centavos: 2500,
            net_tax_centavos: -15050,
            entry_count: 1,
        },
        ytd_from: '2026-01-01',
        ytd_to: '2026-11-30',
        ytd_totals: {
            output_tax_centavos: 525025,
            input_tax_centavos: 250050,
            net_tax_centavos: 274975,
            entry_count: 14,
        },
        notes: [
            'Opening balances are excluded.',
            'Manual adjustments are included.',
            'This is not an official tax filing.',
        ],
        rows: paginator([
            {
                id: 51,
                date: '2026-11-03',
                journal_entry_id: 17,
                entry_number: 'JE-0017',
                reference: 'INV-0012',
                description: 'Invoice reversal',
                source_type: 'sales_invoice',
                is_reversal: true,
                account_code: '2100',
                account_name: 'Output tax account',
                tax_type: 'output',
                debit_centavos: 12550,
                credit_centavos: 0,
                tax_centavos: -12550,
            },
        ]),
    },
};

const totals: PayrollTaxTotals = {
    payslip_count: 1,
    gross_pay_centavos: 1250050,
    taxable_income_centavos: 1200050,
    employee_tax_centavos: 10050,
    employer_tax_centavos: 2500,
    total_tax_centavos: 12550,
};
const ytd: PayrollTaxTotals = {
    payslip_count: 4,
    gross_pay_centavos: 5000050,
    taxable_income_centavos: 4800050,
    employee_tax_centavos: 40050,
    employer_tax_centavos: 10000,
    total_tax_centavos: 50050,
};
const payroll: PayrollTaxReportProps = {
    filters: { from: '2026-11-01', to: '2026-11-30' },
    report: {
        currency: 'AED',
        ytd_from: '2026-01-01',
        ytd_to: '2026-11-30',
        employee_count: 1,
        totals,
        ytd_totals: ytd,
    },
    rows: paginator([
        {
            employee_profile_id: 1,
            lms_staff_id: 7,
            full_name: 'Demo Teacher One',
            staff_no: 'T-007',
            period: totals,
            ytd,
        },
    ]),
};

beforeEach(() => {
    formGet.mockClear();
    routerGet.mockClear();
    formState.errors = {};
    formState.processing = false;
});

describe('tax report filters and navigation', () => {
    it.each(['accounting', 'payroll'] as const)(
        'applies %s dates without inventing presets and keeps exports on the displayed range',
        (kind) => {
            render(
                kind === 'accounting' ? (
                    <AccountingTaxReport {...accounting} />
                ) : (
                    <PayrollTaxReport {...payroll} />
                ),
            );
            expect(
                screen.queryByRole('button', { name: 'This year' }),
            ).not.toBeInTheDocument();
            fireEvent.change(screen.getByLabelText('From'), {
                target: { value: '2026-10-01' },
            });
            fireEvent.change(screen.getByLabelText('To'), {
                target: { value: '2026-10-31' },
            });
            expect(
                screen.getByRole('link', { name: 'Export report' }),
            ).toHaveAttribute(
                'href',
                `/admin/reports/${kind}-tax/export?from=2026-11-01&to=2026-11-30`,
            );
            fireEvent.click(screen.getByRole('button', { name: 'Apply' }));
            expect(formGet).toHaveBeenCalledWith(
                `/admin/reports/${kind}-tax`,
                {
                    from: '2026-10-01',
                    to: '2026-10-31',
                    ...(kind === 'accounting' ? { per_page: 25 } : {}),
                },
                { preserveScroll: true, preserveState: true },
            );
        },
    );

    it.each(['accounting', 'payroll'] as const)(
        'paginates %s with applied dates rather than unsaved input',
        (kind) => {
            render(
                kind === 'accounting' ? (
                    <AccountingTaxReport
                        {...accounting}
                        report={{
                            ...accounting.report,
                            rows: {
                                ...accounting.report.rows,
                                last_page: 2,
                                total: 26,
                            },
                        }}
                    />
                ) : (
                    <PayrollTaxReport
                        {...payroll}
                        rows={{ ...payroll.rows, last_page: 2, total: 26 }}
                    />
                ),
            );
            fireEvent.change(screen.getByLabelText('From'), {
                target: { value: '2026-10-01' },
            });
            fireEvent.click(screen.getByRole('button', { name: 'Next' }));
            expect(routerGet).toHaveBeenCalledWith(
                `/admin/reports/${kind}-tax`,
                {
                    ...(kind === 'accounting'
                        ? accounting.filters
                        : payroll.filters),
                    page: 2,
                },
                { preserveScroll: true, preserveState: true },
            );
        },
    );

    it('shows server validation errors and disables the range during a pending visit', () => {
        formState.errors = {
            to: 'The end date must be on or after the start date.',
        };
        formState.processing = true;
        render(<PayrollTaxReport {...payroll} />);
        expect(screen.getByRole('alert')).toHaveTextContent(
            'The end date must be on or after the start date.',
        );
        expect(screen.getByRole('button', { name: 'Loading…' })).toBeDisabled();
        expect(screen.getByLabelText('From')).toBeDisabled();
        expect(screen.getByLabelText('To')).toBeDisabled();
    });
});

describe('accounting tax report', () => {
    it('separates the selected period from server-provided YTD dates and totals', () => {
        render(<AccountingTaxReport {...accounting} />);
        const period = screen.getByRole('region', { name: 'Selected period' });
        const yearToDate = screen.getByRole('region', {
            name: 'Year-to-date totals',
        });

        expect(period).toHaveTextContent(
            'Posting dates: 1 Nov 2026 – 30 Nov 2026',
        );
        expect(within(period).getByText(/−AED\s*150\.50/)).toBeInTheDocument();
        expect(yearToDate).toHaveTextContent(
            'Posting dates: 1 Jan 2026 – 30 Nov 2026 · 14 tax entries',
        );
        expect(
            within(yearToDate).getByText(/AED\s*5,250\.25/),
        ).toBeInTheDocument();
        expect(
            within(yearToDate).getByText(/AED\s*2,500\.50/),
        ).toBeInTheDocument();
        expect(
            within(yearToDate).getByText(/AED\s*2,749\.75/),
        ).toBeInTheDocument();
        expect(
            within(period).queryByText(/AED\s*5,250\.25/),
        ).not.toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'Export report' }),
        ).toHaveAttribute(
            'href',
            '/admin/reports/accounting-tax/export?from=2026-11-01&to=2026-11-30',
        );
    });

    it('retains YTD activity when the selected period is empty', () => {
        render(
            <AccountingTaxReport
                {...accounting}
                report={{
                    ...accounting.report,
                    totals: {
                        output_tax_centavos: 0,
                        input_tax_centavos: 0,
                        net_tax_centavos: 0,
                        entry_count: 0,
                    },
                    rows: paginator([]),
                }}
            />,
        );
        const period = screen.getByRole('region', { name: 'Selected period' });
        const yearToDate = screen.getByRole('region', {
            name: 'Year-to-date totals',
        });

        expect(within(period).getAllByText(/AED\s*0\.00/)).toHaveLength(3);
        expect(
            within(yearToDate).getByText(/AED\s*2,749\.75/),
        ).toBeInTheDocument();
        expect(
            screen.getByText('No tax activity in this period'),
        ).toBeInTheDocument();
    });

    it('shows signed recorded tax movements in school currency and links the source journal', () => {
        render(<AccountingTaxReport {...accounting} />);
        const row = screen.getByRole('row', { name: /JE-0017/ });
        expect(within(row).getByText(/−AED\s*125\.50/)).toBeInTheDocument();
        expect(within(row).getByText('Reversal')).toBeInTheDocument();
        expect(within(row).getByText('Sales invoice')).toBeInTheDocument();
        expect(
            within(row).getByRole('link', { name: 'JE-0017' }),
        ).toHaveAttribute('href', '/admin/journal-entries/17');
        expect(screen.getByText(/−AED\s*150\.50/)).toBeInTheDocument();
        expect(
            screen.getByText('Opening balances are excluded.'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('This is not an official tax filing.'),
        ).toBeInTheDocument();
    });

    it('keeps the all-page totals when a page contains only one tax line', () => {
        render(
            <AccountingTaxReport
                {...accounting}
                report={{
                    ...accounting.report,
                    totals: {
                        ...accounting.report.totals,
                        entry_count: 27,
                        output_tax_centavos: 100000,
                    },
                }}
            />,
        );
        expect(
            screen.getByText(/27 tax entries across all pages/),
        ).toBeInTheDocument();
        expect(screen.getByText(/AED\s*1,000\.00/)).toBeInTheDocument();
    });

    it('provides a useful empty state', () => {
        render(
            <AccountingTaxReport
                {...accounting}
                report={{ ...accounting.report, rows: paginator([]) }}
            />,
        );
        expect(
            screen.getByText('No tax activity in this period'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('table')).not.toBeInTheDocument();
    });
});

describe('payroll tax report', () => {
    it('distinguishes employee tax, school-paid tax and YTD totals without losing centavos', () => {
        render(<PayrollTaxReport {...payroll} />);
        const row = screen.getByRole('row', { name: /Demo Teacher One/ });

        for (const amount of [
            '12,000.50',
            '100.50',
            '25.00',
            '125.50',
            '500.50',
        ]) {
            expect(row).toHaveTextContent(`AED ${amount}`);
        }

        expect(
            within(row).getByRole('link', { name: 'Demo Teacher One' }),
        ).toHaveAttribute('href', '/admin/reports/employee-history?employee=7');
        expect(
            screen.getByText('Year to date · 4 payslips'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(/Year to date: 1 Jan 2026 – 30 Nov 2026/),
        ).toBeInTheDocument();
        expect(screen.getByText(/AED\s*48,000\.50/)).toBeInTheDocument();
        expect(
            screen.getByText(/does not recalculate tax/),
        ).toBeInTheDocument();
    });

    it('keeps employees with only YTD records visible with a zero selected period', () => {
        const zero = Object.fromEntries(
            Object.keys(totals).map((key) => [key, 0]),
        ) as unknown as PayrollTaxTotals;
        render(
            <PayrollTaxReport
                {...payroll}
                rows={paginator([{ ...payroll.rows.data[0], period: zero }])}
            />,
        );
        const row = screen.getByRole('row', { name: /Demo Teacher One/ });
        expect(within(row).getAllByText(/AED\s*0\.00/)).toHaveLength(4);
        expect(within(row).getByText(/AED\s*500\.50/)).toBeInTheDocument();
    });

    it('explains why no payroll records appear', () => {
        render(<PayrollTaxReport {...payroll} rows={paginator([])} />);
        expect(
            screen.getByText('No recorded payroll tax figures'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(/No approved or posted payroll falls/),
        ).toBeInTheDocument();
    });
});
