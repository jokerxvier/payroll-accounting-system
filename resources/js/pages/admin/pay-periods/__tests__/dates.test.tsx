import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import { PayPeriodDatesDialog } from '@/components/admin/pay-period-dates-dialog';
import PayPeriodsCreate from '@/pages/admin/pay-periods/create';
import PayPeriodsIndex from '@/pages/admin/pay-periods/index';
import { PAYROLL_RUN_STATUS_LABELS } from '@/types/payroll-run';
import type { PayPeriodRow, PayrollRunStatus } from '@/types/payroll-run';

const calls = vi.hoisted(() => ({
    patch: vi.fn(),
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
            <a {...props}>{children}</a>
        ),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, update] = useState(initial);

            return {
                data,
                errors: calls.errors,
                processing: false,
                setData: (key: string, value: unknown) =>
                    update((previous) => ({ ...previous, [key]: value })),
                patch: (url: string, options: unknown) =>
                    calls.patch(url, data, options),
                post: vi.fn(),
                clearErrors: vi.fn(),
                reset: () => update(initial),
            };
        },
    };
});

// Exercise form values and access restrictions without coupling these tests
// to the shared calendar’s month-navigation controls.
vi.mock('@/components/ui/date-picker', () => ({
    DatePicker: ({
        id,
        value,
        onChange,
        disabled,
        ariaInvalid,
    }: {
        id: string;
        value: string;
        onChange: (value: string) => void;
        disabled?: boolean;
        ariaInvalid?: boolean;
    }) => (
        <input
            id={id}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            disabled={disabled}
            aria-invalid={ariaInvalid}
        />
    ),
}));

const period: PayPeriodRow = {
    id: 7,
    code: '2026-05',
    frequency: 'monthly',
    start_date: '2026-05-01',
    end_date: '2026-05-31',
    cutoff_date: null,
    status: 'open',
    revision: 3,
    date_edit: {
        allowed: true,
        blocking_runs: [],
        affected_runs: [
            { id: 11, status: 'computed' },
            { id: 12, status: 'draft' },
        ],
        blocked_reason: null,
    },
};

beforeEach(() => {
    calls.patch.mockReset();
    calls.errors = {};
});

it('requires changed dates and a reason, then sends only the date correction with its revision', () => {
    render(<PayPeriodDatesDialog period={period} onClose={vi.fn()} />);
    expect(
        screen.getByRole('button', { name: 'Save and recalculate' }),
    ).toBeDisabled();
    expect(screen.getByText('Affected payroll runs (2)')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Run #11' })).toBeInTheDocument();
    expect(
        screen.getByText(/current active employees, salaries/),
    ).toBeInTheDocument();
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Earning-period start'), {
        target: { value: '2026-06-01' },
    });
    fireEvent.change(screen.getByLabelText('Earning-period end'), {
        target: { value: '2026-06-30' },
    });
    expect(
        screen.getByRole('button', { name: 'Save and recalculate' }),
    ).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Reason for changing dates'), {
        target: { value: 'Correct earning month' },
    });
    fireEvent.click(
        screen.getByRole('button', { name: 'Save and recalculate' }),
    );
    expect(calls.patch).toHaveBeenCalledWith(
        '/admin/pay-periods/7/dates',
        {
            start_date: '2026-06-01',
            end_date: '2026-06-30',
            cutoff_date: '',
            reason: 'Correct earning month',
            revision: 3,
        },
        expect.objectContaining({ preserveScroll: true }),
    );
});

it.each<PayrollRunStatus>([
    'computing',
    'pending_approval',
    'approved',
    'posted',
    'voided',
])('shows the blocking %s run and disables every date control', (status) => {
    render(
        <PayPeriodDatesDialog
            period={{
                ...period,
                date_edit: {
                    ...period.date_edit,
                    allowed: false,
                    blocking_runs: [{ id: 90, status }],
                    blocked_reason: 'A protected run shares this period.',
                },
            }}
            onClose={vi.fn()}
        />,
    );
    expect(
        screen.getByText('A protected run shares this period.'),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Run #90' })).toBeInTheDocument();
    expect(
        screen.getByText(`: ${PAYROLL_RUN_STATUS_LABELS[status]}`, {
            exact: false,
        }),
    ).toBeInTheDocument();

    for (const name of [
        'Earning-period start',
        'Earning-period end',
        'Approval cutoff (optional)',
        'Reason for changing dates',
    ]) {
        expect(screen.getByLabelText(name)).toBeDisabled();
    }

    expect(
        screen.queryByRole('button', { name: 'Save and recalculate' }),
    ).not.toBeInTheDocument();
    expect(calls.patch).not.toHaveBeenCalled();
});

it('surfaces date and stale revision errors returned by the server', () => {
    calls.errors = {
        end_date: 'Use the last day of the month.',
        revision: 'This period changed. Refresh before editing.',
        dates: 'A shared run became protected.',
    };
    render(<PayPeriodDatesDialog period={period} onClose={vi.fn()} />);
    expect(
        screen.getByText('Use the last day of the month.'),
    ).toBeInTheDocument();
    expect(
        screen.getByText('This period changed. Refresh before editing.'),
    ).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent(
        'A shared run became protected.',
    );
});

it('limits date controls to administrators and separates status editing', () => {
    const { rerender } = render(
        <PayPeriodsIndex
            periods={[period]}
            can={{ create: false, update: false, editDates: false }}
        />,
    );
    expect(
        screen.queryByRole('button', { name: 'Edit dates for 2026-05' }),
    ).not.toBeInTheDocument();
    rerender(
        <PayPeriodsIndex
            periods={[period]}
            can={{ create: true, update: true, editDates: true }}
        />,
    );
    fireEvent.click(
        screen.getByRole('button', { name: 'Edit dates for 2026-05' }),
    );
    expect(screen.getByRole('dialog')).toHaveTextContent(
        'The period code and frequency stay unchanged.',
    );
    expect(
        screen.queryByRole('button', { name: 'Save status' }),
    ).not.toBeInTheDocument();
});

it('explains exact calendar dates and the optional informational cutoff on creation', () => {
    render(<PayPeriodsCreate />);
    expect(
        screen.getByText(/first through the last day of one calendar month/),
    ).toBeInTheDocument();
    expect(screen.getByLabelText('Approval cutoff (optional)')).toHaveValue('');
    expect(
        screen.getByText(/does not block approval automatically/),
    ).toBeInTheDocument();
});
