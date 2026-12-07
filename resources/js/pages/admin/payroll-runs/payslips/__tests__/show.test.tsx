import { render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { expect, it, vi } from 'vitest';
import PayslipShow from '@/pages/admin/payroll-runs/payslips/show';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, ...props }: ComponentProps<'a'>) => (
        <a {...props}>{children}</a>
    ),
}));

const props: ComponentProps<typeof PayslipShow> = {
    run: {
        id: 14,
        status: 'computed',
        is_locked: false,
        is_current: true,
        calculation_revision: null,
        calculation_error: null,
        total_employees: 1,
        total_employee_deductions_centavos: 0,
        total_employer_contributions_centavos: 0,
        total_net_pay_centavos: 5900000,
        started_at: null,
        computed_at: null,
        submitted_at: null,
        approved_at: null,
        posted_at: null,
        voided_at: null,
        created_at: '2026-11-29T00:00:00.000000Z',
        pay_period: {
            id: 1,
            code: 'NOV-2026',
            frequency: 'monthly',
            start_date: '2026-11-01T00:00:00.000000Z',
            end_date: '2026-11-30T00:00:00.000000Z',
            cutoff_date: '2026-11-30',
            revision: 1,
        },
        submitted_by: null,
        approved_by: null,
        posted_by: null,
        voided_by: null,
        bulk_pdf_built_at: null,
        has_bulk_pdf: false,
        ledger_posted_at: null,
        journal_entry: null,
    },
    payslip: {
        id: 173,
        currency: 'AED',
        currency_display: 'code',
        lms_staff_id: 1,
        gross_pay_centavos: 5900000,
        total_employee_deductions_centavos: 0,
        total_employer_contributions_centavos: 0,
        net_pay_centavos: 5900000,
        taxable_income_centavos: 5900000,
        audit_lines: [],
        applied_exemptions: [],
        computed_at: null,
    },
    employee: {
        lms_staff_id: 1,
        staff_no: 'DEMO-001',
        full_name: 'Sample Employee',
        email: null,
        tin: null,
        sss_number: null,
        philhealth_number: null,
        pagibig_number: null,
    },
    school: { name: 'Sample school', tin: null, address: null, logo_url: null },
    earnings: [],
    deductions: [],
    employerLines: [],
    contributions: [],
};

function showPeriod(start: string, end: string) {
    return render(
        <PayslipShow
            {...props}
            run={{
                ...props.run,
                pay_period: {
                    ...props.run.pay_period!,
                    start_date: start,
                    end_date: end,
                },
            }}
        />,
    );
}

it.each([
    [
        '2026-11-01T00:00:00.000000Z',
        '2026-11-30T00:00:00.000000Z',
        '1 – 30 November 2026',
    ],
    ['2026-11-01', '2026-11-30', '1 – 30 November 2026'],
    [
        '2026-11-01T00:00:00+08:00',
        '2026-11-30T23:00:00-08:00',
        '1 – 30 November 2026',
    ],
    [
        '2026-11-16T00:00:00.000000Z',
        '2026-12-15T00:00:00.000000Z',
        '16 Nov 2026 – 15 Dec 2026',
    ],
    ['2026-12-16', '2027-01-15', '16 Dec 2026 – 15 Jan 2027'],
    ['2028-02-01', '2028-02-29', '1 – 29 February 2028'],
])(
    'renders %s to %s consistently in both payslip period locations',
    (start, end, expected) => {
        showPeriod(start, end);
        expect(screen.getAllByText(expected)).toHaveLength(2);
        expect(
            screen.getByText('Period covered').nextElementSibling,
        ).toHaveTextContent(expected);
        expect(screen.queryByText(/Invalid Date/)).not.toBeInTheDocument();
    },
);

it.each([
    ['not-a-date', '2026-11-30'],
    ['2026-11-01', '2026-13-30'],
    ['2026-02-01', '2026-02-30'],
])(
    'handles malformed period dates without printing Invalid Date',
    (start, end) => {
        showPeriod(start, end);
        expect(
            screen.getByText('Period covered').nextElementSibling,
        ).toHaveTextContent('—');
        expect(screen.queryByText(/Invalid Date/)).not.toBeInTheDocument();
    },
);
