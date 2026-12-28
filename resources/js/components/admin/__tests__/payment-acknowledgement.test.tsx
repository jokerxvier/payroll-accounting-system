import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { PaymentAcknowledgement } from '@/components/admin/payment-acknowledgement';
import PaymentShow from '@/pages/admin/accounting/payments/show';
import type {
    PaymentAcknowledgement as Acknowledgement,
    PaymentDetail,
} from '@/types/payment';

const calls = vi.hoisted(() => ({ post: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', async () => {
    const { useEffect, useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
            <a {...props}>{children}</a>
        ),
        router: { post: vi.fn() },
        usePoll: (interval: number, options: unknown) => {
            useEffect(() => {
                const timer = window.setInterval(
                    () => calls.reload(options),
                    interval,
                );

                return () => window.clearInterval(timer);
            }, [interval, options]);
        },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useState(initial);
            const [errors, setErrors] = useState<Record<string, string>>({});
            const [processing, setProcessing] = useState(false);

            return {
                data,
                errors,
                processing,
                setData: (key: string, value: unknown) =>
                    setData((previous) => ({ ...previous, [key]: value })),
                clearErrors: (...keys: string[]) =>
                    setErrors((previous) =>
                        keys.length === 0
                            ? {}
                            : Object.fromEntries(
                                  Object.entries(previous).filter(
                                      ([key]) => !keys.includes(key),
                                  ),
                              ),
                    ),
                post: (url: string, options: { onSuccess?: () => void }) => {
                    setProcessing(true);
                    calls.post(url, data, {
                        ...options,
                        onError: (nextErrors: Record<string, string>) => {
                            setErrors(nextErrors);
                            setProcessing(false);
                        },
                        onSuccess: () => {
                            setProcessing(false);
                            options.onSuccess?.();
                        },
                    });
                },
            };
        },
    };
});

function acknowledgement(
    overrides: Partial<Acknowledgement> = {},
): Acknowledgement {
    return {
        id: 2,
        number: 'PA-2026-00002',
        issue_date: '2026-11-29',
        issued_at: '2026-11-29T08:00:00Z',
        payment_date: '2026-11-26',
        currency: 'AED',
        currency_display: 'code',
        amount_centavos: 10000,
        allocated_centavos: 7500,
        unallocated_centavos: 2500,
        is_voided: false,
        latest_delivery: null,
        can: { download: true, send: true },
        ...overrides,
    };
}

function payment(overrides: Partial<PaymentDetail> = {}): PaymentDetail {
    return {
        id: 7,
        type: 'receipt',
        contact_name: 'Sample customer',
        contact: {
            id: 3,
            name: 'Sample customer',
            email: 'payer@example.com',
            tin: null,
        },
        payment_date: '2026-11-26',
        amount_centavos: 10000,
        allocated_centavos: 7500,
        unallocated_centavos: 2500,
        method: 'bank_transfer',
        reference: 'BANK-123',
        cash_account_name: 'Bank',
        status: 'posted',
        currency: 'PHP',
        currency_display: 'code',
        journal_entry: null,
        notes: null,
        posted_at: '2026-11-26T08:00:00Z',
        voided_at: null,
        void_reason: null,
        allocations: [],
        acknowledgement: null,
        acknowledgement_error: null,
        can: {
            update: false,
            delete: false,
            post: false,
            void: true,
            create_acknowledgement: true,
        },
        ...overrides,
    };
}

function openEmail() {
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
}
function submitEmail() {
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
}
function failSend(errors: Record<string, string>) {
    act(() => calls.post.mock.calls.at(-1)![2].onError(errors));
}

beforeEach(() => {
    calls.post.mockClear();
    calls.reload.mockClear();
});
afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

it('creates one acknowledgement on payment details without another financial form or email', () => {
    render(<PaymentShow payment={payment()} />);
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Create receipt' }));
    expect(calls.post).toHaveBeenCalledWith(
        '/admin/payments/7/acknowledgement',
        {},
        expect.anything(),
    );
    expect(screen.getByRole('button', { name: 'Creating…' })).toBeDisabled();
    expect(calls.post).toHaveBeenCalledTimes(1);
    expect(screen.queryByLabelText('Amount')).not.toBeInTheDocument();
});

it('keeps creation errors beside the action for correction or retry', () => {
    render(<PaymentAcknowledgement payment={payment()} />);
    fireEvent.click(screen.getByRole('button', { name: 'Create receipt' }));
    failSend({ acknowledgement: 'The payment must be posted first.' });
    expect(screen.getByRole('alert')).toHaveTextContent(
        'The payment must be posted first.',
    );
    expect(
        screen.getByRole('button', { name: 'Create receipt' }),
    ).not.toBeDisabled();
});

it.each(['draft', 'voided'] as const)(
    'does not create an acknowledgement for a %s receipt',
    (status) => {
        render(
            <PaymentAcknowledgement
                payment={payment({
                    status,
                    acknowledgement_error:
                        'Only posted customer receipts can be acknowledged.',
                })}
            />,
        );
        expect(
            screen.queryByRole('button', { name: 'Create receipt' }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByText(
                'Only posted customer receipts can be acknowledged.',
            ),
        ).toBeInTheDocument();
    },
);

it('keeps acknowledgements out of supplier disbursements', () => {
    render(
        <PaymentAcknowledgement payment={payment({ type: 'disbursement' })} />,
    );
    expect(screen.queryByText('Payment receipt')).not.toBeInTheDocument();
});

it('shows the permanent reference and frozen currency amounts without another create action', () => {
    render(
        <PaymentAcknowledgement
            payment={payment({ acknowledgement: acknowledgement() })}
        />,
    );
    expect(screen.getByText('PA-2026-00002')).toBeInTheDocument();
    expect(screen.getByText('AED 100.00')).toBeInTheDocument();
    expect(screen.getByText('AED 75.00')).toBeInTheDocument();
    expect(screen.getByText('AED 25.00')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Download PDF' })).toHaveAttribute(
        'href',
        '/admin/payments/7/acknowledgement/pdf',
    );
    expect(
        screen.queryByRole('button', { name: 'Create receipt' }),
    ).not.toBeInTheDocument();
    expect(calls.post).not.toHaveBeenCalled();
});

it('allows auditors to download while hiding creation and email actions', () => {
    render(
        <PaymentAcknowledgement
            payment={payment({
                acknowledgement: acknowledgement({
                    can: { download: true, send: false },
                }),
                can: { ...payment().can, create_acknowledgement: false },
            })}
        />,
    );
    expect(
        screen.getByRole('link', { name: 'Download PDF' }),
    ).toBeInTheDocument();
    expect(
        screen.queryByRole('button', { name: 'Create receipt' }),
    ).not.toBeInTheDocument();
    expect(
        screen.queryByRole('button', { name: 'Send by email' }),
    ).not.toBeInTheDocument();
});

it('prefills the current contact email and requires manual confirmation', () => {
    render(
        <PaymentAcknowledgement
            payment={payment({ acknowledgement: acknowledgement() })}
        />,
    );
    openEmail();
    expect(screen.getByLabelText('Recipient email')).toHaveValue(
        'payer@example.com',
    );
    expect(calls.post).not.toHaveBeenCalled();
    fireEvent.change(screen.getByLabelText('Recipient email'), {
        target: { value: 'billing@example.com' },
    });
    submitEmail();
    expect(calls.post).toHaveBeenCalledWith(
        '/admin/payments/7/acknowledgement/send',
        { email: 'billing@example.com', idempotency_key: expect.any(String) },
        expect.anything(),
    );
});

it('keeps field and operation errors in the email dialog with the same retry key', () => {
    render(
        <PaymentAcknowledgement
            payment={payment({ acknowledgement: acknowledgement() })}
        />,
    );
    openEmail();
    submitEmail();
    const firstKey = calls.post.mock.calls[0][1].idempotency_key;
    failSend({
        email: 'Enter a valid recipient email.',
        acknowledgement: 'The email service is unavailable.',
    });
    const dialog = screen.getByRole('dialog');
    expect(
        within(dialog).getByText('Enter a valid recipient email.'),
    ).toBeInTheDocument();
    expect(within(dialog).getByRole('alert')).toHaveTextContent(
        'The email service is unavailable.',
    );
    expect(screen.getByLabelText('Recipient email')).toHaveAttribute(
        'aria-invalid',
        'true',
    );
    fireEvent.change(screen.getByLabelText('Recipient email'), {
        target: { value: 'fixed@example.com' },
    });
    expect(
        screen.queryByText('Enter a valid recipient email.'),
    ).not.toBeInTheDocument();
    submitEmail();
    expect(calls.post.mock.calls[1][1].idempotency_key).toBe(firstKey);
    failSend({ acknowledgement: 'Still unavailable.' });
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    openEmail();
    submitEmail();
    expect(calls.post.mock.calls[2][1].idempotency_key).not.toBe(firstKey);
});

it('generates a valid email retry key on HTTP and prevents an empty recipient', () => {
    vi.stubGlobal('crypto', {
        getRandomValues: crypto.getRandomValues.bind(crypto),
    });
    render(
        <PaymentAcknowledgement
            payment={payment({
                contact: null,
                acknowledgement: acknowledgement(),
            })}
        />,
    );
    openEmail();
    expect(screen.getByRole('button', { name: 'Send PDF' })).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Recipient email'), {
        target: { value: 'payer@example.com' },
    });
    submitEmail();
    expect(calls.post.mock.calls[0][1].idempotency_key).toMatch(
        /^[\da-f]{8}-[\da-f]{4}-4[\da-f]{3}-[89ab][\da-f]{3}-[\da-f]{12}$/,
    );
});

it('retains a VOID download and blocks an already open send dialog after voiding', () => {
    const initial = payment({ acknowledgement: acknowledgement() });
    const view = render(<PaymentAcknowledgement payment={initial} />);
    openEmail();
    view.rerender(
        <PaymentAcknowledgement
            payment={{
                ...initial,
                status: 'voided',
                acknowledgement: acknowledgement({ is_voided: true }),
            }}
        />,
    );
    expect(screen.getByText('VOID')).toBeInTheDocument();
    expect(
        screen.getByRole('link', { name: 'Download PDF' }),
    ).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(
        screen.queryByRole('button', { name: 'Send by email' }),
    ).not.toBeInTheDocument();
    expect(calls.post).not.toHaveBeenCalled();
});

it('refreshes queued delivery status only and stops when cancelled', () => {
    vi.useFakeTimers();
    const delivery: NonNullable<Acknowledgement['latest_delivery']> = {
        id: 4,
        recipient: 'payer@example.com',
        status: 'queued',
        queued_at: '2026-11-29T08:00:00Z',
        sent_at: null,
        failed_at: null,
        cancelled_at: null,
        last_error: null,
    };
    const view = render(
        <PaymentAcknowledgement
            payment={payment({
                acknowledgement: acknowledgement({ latest_delivery: delivery }),
            })}
        />,
    );
    act(() => {
        vi.advanceTimersByTime(5000);
    });
    expect(calls.reload).toHaveBeenCalledWith({ only: ['payment'] });
    view.rerender(
        <PaymentAcknowledgement
            payment={payment({
                status: 'voided',
                acknowledgement: acknowledgement({
                    is_voided: true,
                    latest_delivery: {
                        ...delivery,
                        status: 'cancelled',
                        last_error: 'Payment was voided before sending.',
                    },
                }),
            })}
        />,
    );
    act(() => {
        vi.advanceTimersByTime(10000);
    });
    expect(calls.reload).toHaveBeenCalledTimes(1);
    expect(screen.getByText('Email cancelled')).toBeInTheDocument();
    expect(
        screen.getByText('The email to payer@example.com was not sent.'),
    ).toBeInTheDocument();
    expect(
        screen.getByText('Payment was voided before sending.'),
    ).toBeInTheDocument();
});

it.each(['failed', 'sent'] as const)(
    'shows %s email status without starting refreshes',
    (status) => {
        vi.useFakeTimers();
        render(
            <PaymentAcknowledgement
                payment={payment({
                    acknowledgement: acknowledgement({
                        latest_delivery: {
                            id: 4,
                            recipient: 'payer@example.com',
                            status,
                            queued_at: null,
                            sent_at: null,
                            failed_at: null,
                            cancelled_at: null,
                            last_error:
                                status === 'failed'
                                    ? 'Mail delivery is temporarily unavailable.'
                                    : null,
                        },
                    }),
                })}
            />,
        );
        expect(
            screen.getByText(
                status === 'failed'
                    ? 'Delivery could not be confirmed'
                    : 'Email sent',
            ),
        ).toBeInTheDocument();

        if (status === 'failed') {
            expect(
                screen.getByText(
                    'Delivery to payer@example.com could not be confirmed.',
                ),
            ).toBeInTheDocument();
            expect(
                screen.getByText(
                    'Check with the recipient before starting another send attempt.',
                ),
            ).toBeInTheDocument();
            expect(screen.queryByText(/was not sent/)).not.toBeInTheDocument();
        }

        act(() => {
            vi.advanceTimersByTime(10000);
        });
        expect(calls.reload).not.toHaveBeenCalled();
    },
);

it('offers a draft preview before posting and a printable copy after issue', () => {
    const { rerender } = render(
        <PaymentAcknowledgement payment={payment({ status: 'draft' })} />,
    );

    expect(screen.getByRole('link', { name: 'Preview draft' })).toHaveAttribute(
        'href',
        '/admin/payments/7/acknowledgement/preview',
    );

    rerender(
        <PaymentAcknowledgement
            payment={payment({ acknowledgement: acknowledgement() })}
        />,
    );

    expect(
        screen.queryByRole('link', { name: 'Preview draft' }),
    ).not.toBeInTheDocument();
    expect(
        screen.getByRole('link', { name: 'Preview and print' }),
    ).toHaveAttribute('href', '/admin/payments/7/acknowledgement/pdf?inline=1');
});
