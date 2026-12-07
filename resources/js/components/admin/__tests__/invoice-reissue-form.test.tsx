import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import InvoiceReissue from '@/pages/admin/accounting/invoices/reissue';
import type { InvoiceReissueProps } from '@/types';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const { useRef, useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ href, children, ...rest }: React.ComponentProps<'a'>) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useState(initial);
            const [errors, setErrors] = useState<Record<string, string>>({});
            const transform = useRef<(value: T) => unknown>((value) => value);

            return {
                data,
                errors,
                processing: false,
                setData: (
                    key: keyof T | ((previous: T) => T),
                    value?: T[keyof T],
                ) => {
                    if (typeof key === 'function') {
                        setData(key);
                    } else {
                        setData((previous) => ({ ...previous, [key]: value }));
                    }
                },
                transform: (callback: (value: T) => unknown) => {
                    transform.current = callback;
                },
                setError: (key: string, value: string) =>
                    setErrors((previous) => ({ ...previous, [key]: value })),
                clearErrors: (key: string) =>
                    setErrors((previous) => {
                        const next = { ...previous };
                        delete next[key];

                        return next;
                    }),
                post: (url: string, options: { onError?: () => void }) => {
                    post(url, transform.current(data), {
                        ...options,
                        onError: (next: Record<string, string>) => {
                            setErrors(next);
                            options.onError?.();
                        },
                    });
                },
                put: vi.fn(),
            };
        },
    };
});

vi.mock('sonner', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));

const props: InvoiceReissueProps = {
    invoice: {
        id: 34,
        number: 'INV-2026-00003',
        type: 'sales',
        contact_id: 7,
        lms_student_id: null,
        reference: 'AED-RECURRING-DEMO',
        issue_date: '2026-11-30',
        due_date: '2026-12-07',
        is_vat_inclusive: false,
        notes: 'Review the tuition amount.',
        terms: 'Pay within seven days.',
        lines: [
            {
                description: 'Monthly tuition',
                quantity: '1',
                unit_price_centavos: 100000,
                account_id: 107,
                tax_rate_id: null,
            },
        ],
    },
    defaultReversalDate: '2026-11-30',
    contactOptions: [{ id: 7, name: 'Demo Customer', tin: null }],
    accountOptions: [
        {
            id: 107,
            code: '4100',
            name: 'Tuition Fee Income',
            type: 'income',
            normal_balance: 'credit',
        },
    ],
    taxRateOptions: [],
};

beforeEach(() => post.mockClear());

function typeText(label: string, value: string): void {
    const input = screen.getByLabelText(label) as HTMLInputElement;

    for (const character of value) {
        fireEvent.change(input, { target: { value: input.value + character } });
    }
}

describe('reviewing an invoice replacement', () => {
    it('copies the editable details and returns to the original without changing it', () => {
        render(<InvoiceReissue {...props} />);

        expect(
            screen.getByRole('heading', { name: 'Void & Reissue' }),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('Customer')).toHaveTextContent(
            'Demo Customer',
        );
        expect(screen.getByLabelText('Reference')).toHaveValue(
            'AED-RECURRING-DEMO',
        );
        expect(screen.getByLabelText('Line 1 description')).toHaveValue(
            'Monthly tuition',
        );
        expect(screen.getByLabelText('Line 1 unit price')).toHaveValue(
            '1,000.00',
        );
        expect(screen.getByLabelText('Line 1 account')).toHaveTextContent(
            'Tuition Fee Income',
        );
        expect(screen.getByLabelText('Issue date')).toHaveTextContent(
            'Nov 30, 2026',
        );
        expect(screen.getByLabelText('Due date')).toHaveTextContent(
            'Dec 7, 2026',
        );
        expect(screen.getByLabelText('Void date')).toHaveTextContent(
            'Nov 30, 2026',
        );
        expect(screen.getByLabelText('Terms')).toHaveValue(
            'Pay within seven days.',
        );
        expect(screen.getByLabelText('Internal notes')).toHaveValue(
            'Review the tuition amount.',
        );
        expect(screen.getByRole('link', { name: 'Cancel' })).toHaveAttribute(
            'href',
            '/admin/invoices/34',
        );
        expect(
            screen.getByRole('link', { name: 'INV-2026-00003' }),
        ).toHaveAttribute('href', '/admin/invoices/34');
        expect(
            screen.getByText(
                /original invoice remains unchanged until you submit/,
            ),
        ).toBeInTheDocument();
        expect(screen.queryByLabelText('Frequency')).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Fill with demo data' }),
        ).not.toBeInTheDocument();
        expect(post).not.toHaveBeenCalled();
    });

    it('requires a reason and submits reviewed corrections as a replacement without a new schedule', () => {
        render(<InvoiceReissue {...props} />);
        const submit = screen.getByRole('button', {
            name: 'Void & create replacement',
        });

        expect(submit).toBeDisabled();
        typeText('Reason', '   ');
        expect(submit).toBeDisabled();
        typeText('Reason', 'Incorrect tuition amount  ');
        fireEvent.change(screen.getByLabelText('Line 1 unit price'), {
            target: { value: '' },
        });
        typeText('Line 1 unit price', '950.50');
        fireEvent.click(submit);

        expect(post).toHaveBeenCalledOnce();
        expect(post).toHaveBeenCalledWith(
            '/admin/invoices/34/reissue',
            expect.objectContaining({
                reason: 'Incorrect tuition amount',
                reversal_date: '2026-11-30',
                contact_id: 7,
                type: 'sales',
                issue_date: '2026-11-30',
                due_date: '2026-12-07',
                repeat: false,
                recurrence: null,
                lines: [
                    { ...props.invoice.lines[0], unit_price_centavos: 95050 },
                ],
            }),
            expect.any(Object),
        );
        const payload = post.mock.calls[0][1] as Record<string, unknown>;
        expect(payload).not.toHaveProperty('number');
        expect(payload).not.toHaveProperty('replaces_invoice_id');
        expect(payload).not.toHaveProperty('approved_at');
    });

    it('keeps review details and the refusal visible when the server cannot reissue', () => {
        render(<InvoiceReissue {...props} />);
        typeText('Reason', 'Wrong amount');
        fireEvent.click(
            screen.getByRole('button', { name: 'Void & create replacement' }),
        );
        const options = post.mock.calls[0][2] as {
            onError: (errors: Record<string, string>) => void;
        };

        act(() =>
            options.onError({
                reversal_date: 'The accounting period is closed.',
                reissue: 'The original invoice has not been changed.',
            }),
        );

        expect(
            screen.getByText('The accounting period is closed.'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('The original invoice has not been changed.'),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('Void date')).toHaveAttribute(
            'aria-invalid',
            'true',
        );
        expect(screen.getByLabelText('Reason')).toHaveValue('Wrong amount');
        expect(screen.getByLabelText('Line 1 description')).toHaveValue(
            'Monthly tuition',
        );
    });
});
