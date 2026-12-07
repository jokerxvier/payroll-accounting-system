import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { RecurringInvoiceForm } from '@/components/admin/recurring-invoice-form';
import type { RecurringInvoiceEditable } from '@/types';
import { recurringFrequencyLabel } from '@/types';

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
            <a {...props}>{children}</a>
        ),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setData((previous) => ({ ...previous, [key]: value })),
                errors: {},
                processing: false,
                put: vi.fn(),
            };
        },
    };
});

const schedule: RecurringInvoiceEditable = {
    id: 1,
    name: 'Tuition',
    type: 'sales',
    contact_id: 1,
    lms_student_id: null,
    reference: null,
    is_vat_inclusive: false,
    notes: null,
    terms: null,
    frequency: 'custom',
    interval_months: 5,
    cadence_locked: true,
    day_of_month: 31,
    starts_on: '2026-08-31',
    ends_on: null,
    due_days: null,
    is_active: true,
    lines: [
        {
            description: 'Tuition',
            quantity: '1',
            unit_price_centavos: 10000,
            account_id: 1,
            tax_rate_id: null,
        },
    ],
};

function show(locked = true): void {
    render(
        <RecurringInvoiceForm
            mode={{
                kind: 'edit',
                schedule: { ...schedule, cadence_locked: locked },
            }}
            contactOptions={[{ id: 1, name: 'Customer', tin: null }]}
            accountOptions={[]}
            taxRateOptions={[]}
        />,
    );
}

it('locks used cadence fields while leaving future template and end dates editable', () => {
    show();

    for (const label of [
        'Every',
        'Number of months',
        'On day',
        'First invoice',
    ]) {
        expect(screen.getByLabelText(label)).toBeDisabled();
    }

    expect(screen.getByLabelText('Stop after')).not.toBeDisabled();
    expect(screen.getByLabelText('Name')).not.toBeDisabled();
    expect(
        screen.getByText(/pause it and create a new schedule/),
    ).toBeInTheDocument();
});

it('lets an unused schedule change its custom interval', () => {
    show(false);
    fireEvent.change(screen.getByLabelText('Number of months'), {
        target: { value: '7' },
    });
    expect(screen.getByLabelText('Number of months')).toHaveValue(7);
    expect(recurringFrequencyLabel('custom', 7)).toBe('Every 7 months');
});
