import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ExpectedPaymentDialog } from '@/components/admin/expected-payment-dialog';

const put = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useState(initial);
            const [errors, setErrors] = useState<Record<string, string>>({});

            return {
                data,
                errors,
                processing: false,
                setData: (key: keyof T, value: T[keyof T]) =>
                    setData((previous) => ({ ...previous, [key]: value })),
                put: (url: string, options: object) =>
                    put(url, data, { ...options, onError: setErrors }),
            };
        },
    };
});

beforeEach(() => put.mockClear());

const bill = {
    id: 9,
    type: 'purchase' as const,
    number: 'BILL-00009',
    due_date: '2026-06-30',
    expected_payment_date: '2026-06-20',
    expected_payment_note: 'After payroll',
};

describe('ExpectedPaymentDialog', () => {
    it('starts from the saved values and says the due date is unaffected', () => {
        render(<ExpectedPaymentDialog invoice={bill} onClose={vi.fn()} />);

        expect(
            screen.getByRole('heading', {
                name: 'Planned date for BILL-00009',
            }),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('Planned date')).toHaveTextContent(
            'Jun 20, 2026',
        );
        expect(screen.getByLabelText('Note')).toHaveValue('After payroll');
        expect(
            screen.getByText(/due date stays 2026-06-30/i),
        ).toBeInTheDocument();
    });

    it('saves to its own route and closes only on success', () => {
        const onClose = vi.fn();
        render(<ExpectedPaymentDialog invoice={bill} onClose={onClose} />);

        fireEvent.change(screen.getByLabelText('Note'), {
            target: { value: 'Friday run' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Save' }));

        expect(put).toHaveBeenCalledWith(
            '/admin/invoices/9/expected-payment',
            {
                expected_payment_date: '2026-06-20',
                expected_payment_note: 'Friday run',
            },
            expect.anything(),
        );
        expect(onClose).not.toHaveBeenCalled();
        put.mock.calls[0][2].onSuccess();
        expect(onClose).toHaveBeenCalledOnce();
    });

    it('uses the customer wording on a sales invoice', () => {
        render(
            <ExpectedPaymentDialog
                invoice={{
                    ...bill,
                    type: 'sales',
                    expected_payment_date: null,
                }}
                onClose={vi.fn()}
            />,
        );

        expect(screen.getByLabelText('Expected date')).toHaveTextContent(
            'No date',
        );
    });
});
