import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import PayrollRunShow from '@/pages/admin/payroll-runs/show';
import type { Paginator } from '@/types/pagination';
import type {
    PayrollRunCanFlags,
    PayrollRunStatus,
    PayrollRunSummary,
    PayslipSummary,
} from '@/types/payroll-run';

const visits = vi.hoisted(() => ({
    post: vi.fn(),
    delete: vi.fn(),
    reload: vi.fn(),
}));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
        <a {...props}>{children}</a>
    ),
    router: { ...visits, get: vi.fn() },
}));

const run: PayrollRunSummary = {
    id: 9,
    currency: 'PHP',
    currency_display: 'code',
    status: 'computed',
    is_locked: false,
    calculation_revision: 'calculation-3',
    calculation_error: null,
    is_current: true,
    total_employees: 1,
    total_employee_deductions_centavos: 100,
    total_employer_contributions_centavos: 200,
    total_net_pay_centavos: 10000,
    started_at: '2026-05-31T10:00:00Z',
    computed_at: '2026-05-31T10:01:00Z',
    submitted_at: null,
    approved_at: null,
    posted_at: null,
    voided_at: null,
    created_at: '2026-05-31T10:00:00Z',
    pay_period: {
        id: 7,
        code: '2026-05',
        frequency: 'monthly',
        start_date: '2026-05-01',
        end_date: '2026-05-31',
        cutoff_date: '2026-06-03',
        revision: 3,
    },
    submitted_by: null,
    approved_by: null,
    posted_by: null,
    voided_by: null,
    bulk_pdf_built_at: '2026-05-31T10:02:00Z',
    has_bulk_pdf: true,
    ledger_posted_at: null,
    journal_entry: null,
};
const payslips: Paginator<PayslipSummary> = {
    data: [
        {
            id: 1,
            lms_staff_id: 1,
            staff_name: 'Sample Employee',
            gross_pay_centavos: 10100,
            total_employee_deductions_centavos: 100,
            total_employer_contributions_centavos: 200,
            net_pay_centavos: 10000,
            taxable_income_centavos: 10100,
            applied_exemptions: [],
            audit_lines: [],
        },
    ],
    current_page: 1,
    last_page: 1,
    per_page: 50,
    total: 1,
    from: 1,
    to: 1,
    links: [],
};
const can: PayrollRunCanFlags = {
    submit: false,
    approve: false,
    post: false,
    void: false,
    delete: false,
    recalculate: false,
    download_payslips: true,
    build_bulk_pdfs: true,
    manage_period_dates: false,
};

function show(
    runOverrides: Partial<PayrollRunSummary> = {},
    permissions: Partial<PayrollRunCanFlags> = {},
) {
    return render(
        <PayrollRunShow
            run={{ ...run, ...runOverrides }}
            can={{ ...can, ...permissions }}
            payslips={payslips}
            progress={{ persisted_payslips: 1, total_employees: 1 }}
        />,
    );
}

beforeEach(() => {
    visits.post.mockReset();
    visits.delete.mockReset();
    visits.reload.mockReset();
});
afterEach(() => vi.useRealTimers());

it('explains why the preparer must use a different approver', () => {
    render(
        <PayrollRunShow
            run={{ ...run, status: 'pending_approval' }}
            can={can}
            payslips={payslips}
            progress={{ persisted_payslips: 1, total_employees: 1 }}
            approval_blocked_reason="You prepared or submitted this payroll. Another authorised approver must approve it."
        />,
    );
    expect(
        screen.getByText('Another approver is required'),
    ).toBeInTheDocument();
    expect(
        screen.getByText(/You prepared or submitted this payroll/),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('button', { name: 'Approve' }),
    ).not.toBeInTheDocument();
});

it('offers approval without posting, voiding, or recalculation for a dedicated approver', () => {
    show(
        { status: 'pending_approval' },
        { approve: true, build_bulk_pdfs: false },
    );
    expect(screen.getByRole('button', { name: 'Approve' })).toBeInTheDocument();

    for (const name of [
        'Post',
        'Void',
        'Recalculate',
        'Submit for approval',
        'Manage period dates',
    ]) {
        expect(screen.queryByRole('button', { name })).not.toBeInTheDocument();
        expect(screen.queryByRole('link', { name })).not.toBeInTheDocument();
    }
});

it.each([
    {
        status: 'computed' as const,
        permission: 'submit' as const,
        button: 'Submit for approval',
        endpoint: 'submit',
    },
    {
        status: 'pending_approval' as const,
        permission: 'approve' as const,
        button: 'Approve',
        endpoint: 'approve',
    },
    {
        status: 'approved' as const,
        permission: 'post' as const,
        button: 'Post',
        confirm: 'Post run',
        endpoint: 'post',
    },
])(
    'offers the $button action only for its valid state and sends the displayed calculation revision',
    ({ status, permission, button, confirm, endpoint }) => {
        show({ status }, { [permission]: true });
        fireEvent.click(screen.getByRole('button', { name: button }));
        fireEvent.click(
            within(screen.getByRole('alertdialog')).getByRole('button', {
                name: confirm ?? button,
            }),
        );
        expect(visits.post).toHaveBeenCalledWith(
            `/admin/payroll-runs/9/${endpoint}`,
            { calculation_revision: 'calculation-3' },
            expect.objectContaining({ preserveScroll: true }),
        );
    },
);

it('does not offer direct posting from computed even if an old permission flag says yes', () => {
    show({}, { submit: true, post: true });
    expect(
        screen.getByRole('button', { name: 'Submit for approval' }),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('button', { name: 'Post' }),
    ).not.toBeInTheDocument();
    expect(screen.getByText(/Approval cutoff: 3 Jun 2026/)).toBeInTheDocument();
});

it('shows a readable calendar period and cutoff when Laravel serializes dates as timestamps', () => {
    show(
        {
            pay_period: {
                ...run.pay_period!,
                start_date: '2026-11-01T00:00:00.000000Z',
                end_date: '2026-11-30T00:00:00.000000Z',
                cutoff_date: '2026-12-03T00:00:00.000000Z',
            },
        },
        {
            submit: true,
            recalculate: true,
            manage_period_dates: true,
            delete: true,
        },
    );

    expect(
        screen.getByRole('heading', { name: 'Payroll run #9' }),
    ).toBeInTheDocument();
    expect(screen.getByText('1 Nov 2026 – 30 Nov 2026')).toBeInTheDocument();
    expect(screen.getByText(/Approval cutoff: 3 Dec 2026/)).toBeInTheDocument();
    const preparation = screen.getByRole('group', {
        name: 'Payroll preparation',
    });
    expect(
        within(preparation).getByRole('button', { name: 'Recalculate' }),
    ).toBeInTheDocument();
    expect(
        within(preparation).getByRole('link', { name: 'Manage period dates' }),
    ).toBeInTheDocument();
    expect(
        within(
            screen.getByRole('group', { name: 'Destructive payroll actions' }),
        ).getByRole('button', { name: 'Delete' }),
    ).toBeInTheDocument();
    expect(
        screen.getByRole('button', { name: 'Submit for approval' }),
    ).toBeInTheDocument();
});

it('suppresses approval, posting and document actions for stale results', () => {
    show(
        { is_current: false },
        { submit: true, approve: true, post: true, recalculate: true },
    );
    expect(screen.getByText('Recalculation required')).toBeInTheDocument();

    for (const name of [
        'Submit for approval',
        'Approve',
        'Post',
        'Build ZIP',
        'Rebuild ZIP',
    ]) {
        expect(screen.queryByRole('button', { name })).not.toBeInTheDocument();
    }

    expect(
        screen.queryByRole('link', { name: 'Download all (ZIP)' }),
    ).not.toBeInTheDocument();
    expect(
        screen.getByRole('button', { name: 'Recalculate' }),
    ).toBeInTheDocument();
});

it('shows calculation failures and retries the same revision after confirmation', () => {
    show(
        {
            status: 'draft',
            is_current: false,
            calculation_error: 'Contribution configuration is missing.',
        },
        { recalculate: true },
    );
    expect(screen.getByText('Payroll calculation failed')).toBeInTheDocument();
    expect(
        screen.getByText('Contribution configuration is missing.'),
    ).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Retry calculation' }));
    const dialog = screen.getByRole('alertdialog');
    expect(dialog).toHaveTextContent('current active employees, salaries');
    fireEvent.click(
        within(dialog).getByRole('button', { name: 'Recalculate run' }),
    );
    expect(visits.post).toHaveBeenCalledWith(
        '/admin/payroll-runs/9/recalculate',
        { calculation_revision: 'calculation-3' },
        expect.anything(),
    );
});

it('shows stale request errors returned by transitions', () => {
    visits.post.mockImplementation(
        (
            _url: string,
            _data: unknown,
            options: {
                onError: (errors: Record<string, string>) => void;
                onFinish: () => void;
            },
        ) => {
            options.onError({
                calculation_revision:
                    'The calculation changed. Refresh this page.',
            });
            options.onFinish();
        },
    );
    show({}, { submit: true });
    fireEvent.click(
        screen.getByRole('button', { name: 'Submit for approval' }),
    );
    fireEvent.click(
        within(screen.getByRole('alertdialog')).getByRole('button', {
            name: 'Submit for approval',
        }),
    );
    expect(screen.getByRole('alert')).toHaveTextContent(
        'The calculation changed. Refresh this page.',
    );
});

it.each<PayrollRunStatus>([
    'computing',
    'pending_approval',
    'approved',
    'posted',
    'voided',
])('never shows deletion for protected %s history', (status) => {
    show({ status }, { delete: true });
    expect(
        screen.queryByRole('button', { name: 'Delete' }),
    ).not.toBeInTheDocument();
});

it('sends the revision when deleting an eligible draft', () => {
    show({ status: 'draft' }, { delete: true });
    fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
    fireEvent.change(screen.getByLabelText('Type delete to confirm'), {
        target: { value: 'delete' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Delete run' }));
    expect(visits.delete).toHaveBeenCalledWith(
        '/admin/payroll-runs/9',
        expect.objectContaining({
            data: { calculation_revision: 'calculation-3' },
        }),
    );
});

it('refreshes action permissions with calculation progress', () => {
    vi.useFakeTimers();
    show({ status: 'computing', is_current: false });
    act(() => vi.advanceTimersByTime(2000));
    expect(visits.reload).toHaveBeenCalledWith({
        only: ['run', 'payslips', 'progress', 'can'],
    });
});
