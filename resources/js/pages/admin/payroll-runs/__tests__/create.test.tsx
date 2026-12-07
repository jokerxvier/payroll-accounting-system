import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import PayrollRunsCreate from '@/pages/admin/payroll-runs/create';
import type { PayPeriodOption } from '@/types/payroll-run';

const posted = vi.hoisted(() => vi.fn());
const serverErrors = vi.hoisted(() => ({
    values: {} as Record<string, string>,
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
                errors: serverErrors.values,
                processing: false,
                setData: (key: string, value: unknown) =>
                    update((previous) => ({ ...previous, [key]: value })),
                post: (url: string) => posted(url, data),
            };
        },
    };
});

const period: PayPeriodOption & { revision: number } = {
    id: 1,
    code: '2026-05',
    frequency: 'monthly',
    start_date: '2026-05-01',
    end_date: '2026-05-31',
    locked_by_run: null,
    revision: 3,
};

beforeEach(() => {
    posted.mockClear();
    serverErrors.values = {};
});

it('keeps protected periods unselectable and defaults to an available period', () => {
    render(
        <PayrollRunsCreate
            periods={[
                { ...period, locked_by_run: { id: 11, status: 'computing' } },
                {
                    ...period,
                    id: 2,
                    code: '2026-06',
                    locked_by_run: { id: 12, status: 'pending_approval' },
                },
                { ...period, id: 3, code: '2026-07', revision: 7 },
            ]}
            active_employee_count={5}
        />,
    );
    const choices = screen.getAllByRole('radio');
    expect(choices).toHaveLength(1);
    expect(choices[0]).toBeChecked();
    expect(screen.getByRole('link', { name: 'Open run #11' })).toHaveAttribute(
        'href',
        '/admin/payroll-runs/11',
    );
    expect(
        screen.getByRole('link', { name: 'Open run #12' }),
    ).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Generate payroll' }));
    expect(posted).toHaveBeenCalledWith('/admin/payroll-runs', {
        pay_period_id: '3',
        period_revision: 7,
    });
});

it('submits the revision of the newly selected period', () => {
    render(
        <PayrollRunsCreate
            periods={[
                period,
                { ...period, id: 2, code: '2026-06', revision: 9 },
            ]}
            active_employee_count={5}
        />,
    );
    fireEvent.click(screen.getByRole('radio', { name: /2026-06/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Generate payroll' }));
    expect(posted).toHaveBeenCalledWith('/admin/payroll-runs', {
        pay_period_id: '2',
        period_revision: 9,
    });
});

it('shows a stale period revision error next to the period choices', () => {
    serverErrors.values = {
        period_revision:
            'This period changed. Refresh before generating payroll.',
    };
    render(<PayrollRunsCreate periods={[period]} active_employee_count={5} />);
    expect(screen.getByRole('alert')).toHaveTextContent(
        'This period changed. Refresh before generating payroll.',
    );
});

it('explains why generation is unavailable without suggesting deletion of protected runs', () => {
    render(
        <PayrollRunsCreate
            periods={[
                { ...period, locked_by_run: { id: 11, status: 'computing' } },
            ]}
            active_employee_count={5}
        />,
    );
    expect(
        screen.getByRole('button', { name: 'Generate payroll' }),
    ).toBeDisabled();
    expect(screen.getByRole('status')).toHaveTextContent(
        'Open an existing run to finish or recover its calculation.',
    );
    expect(screen.queryByText(/Void or delete/)).not.toBeInTheDocument();
});
