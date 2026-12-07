import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { ContactStatementEmail } from '@/components/admin/contact-statement-email';
import type {
    ContactStatementDelivery,
    ContactStatementShowProps,
} from '@/types/contact-statement';

const calls = vi.hoisted(() => ({ post: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', async () => {
    const { useEffect, useState } = await import('react');

    return {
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

function delivery(
    overrides: Partial<ContactStatementDelivery> = {},
): ContactStatementDelivery {
    return {
        id: 5,
        recipient: 'previous@example.test',
        status: 'sent',
        queued_at: '2026-11-30T09:00:00Z',
        attempted_at: '2026-11-30T09:00:01Z',
        sent_at: '2026-11-30T09:00:02Z',
        failed_at: null,
        last_error: null,
        ...overrides,
    };
}
function statement(
    overrides: Partial<ContactStatementShowProps['statement']> = {},
): ContactStatementShowProps['statement'] {
    return {
        id: 9,
        number: 'SOA-2026-00009',
        type: 'customer',
        from: '2026-11-01',
        to: '2026-11-30',
        issued_at: '2026-11-30T08:00:00Z',
        issued_by: 'Finance',
        contact_name: 'Sample customer',
        currency: 'AED',
        currency_display: 'code',
        recipient_email: 'current@example.test',
        deliveries: [],
        snapshot: {
            type: 'customer',
            currency: 'AED',
            currency_display: 'code',
            contact: {
                id: 2,
                name: 'Sample customer',
                code: 'C-02',
                email: 'old@example.test',
                address: null,
                tin: null,
            },
            period: { from: '2026-11-01', to: '2026-11-30' },
            opening: {
                unpaid_centavos: 0,
                unapplied_credit_centavos: 0,
                advance_centavos: 0,
                net_centavos: 0,
            },
            closing: {
                unpaid_centavos: 800000,
                unapplied_credit_centavos: 0,
                advance_centavos: 0,
                net_centavos: 800000,
            },
            activity: [],
            invoices: [],
            credits: [],
            advances: [],
            blocking_errors: [],
            warnings: [],
            source_fingerprint: 'test',
        },
        ...overrides,
    };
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

it('requires confirmation and uses the current contact address while attaching the saved statement', () => {
    render(<ContactStatementEmail statement={statement()} canSend />);
    expect(calls.post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    expect(screen.getByRole('dialog')).toHaveTextContent('saved statement PDF');
    expect(screen.getByLabelText('Recipient email')).toHaveValue(
        'current@example.test',
    );
    fireEvent.change(screen.getByLabelText('Recipient email'), {
        target: { value: 'chosen@example.test' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    expect(calls.post).toHaveBeenCalledWith(
        '/admin/reports/contact-statements/9/send',
        {
            email: 'chosen@example.test',
            idempotency_key: expect.stringMatching(/^[a-f0-9-]{36}$/),
        },
        expect.objectContaining({ preserveScroll: true }),
    );
    expect(screen.getByRole('button', { name: 'Queuing…' })).toBeDisabled();
});

it('retains the send intent across validation or network retries and creates a new one on deliberate resend', () => {
    render(<ContactStatementEmail statement={statement()} canSend />);
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    const first = calls.post.mock.calls[0][1].idempotency_key;
    act(() =>
        calls.post.mock.calls[0][2].onError({
            email: 'Check this email.',
            statement: 'Try this request again.',
        }),
    );
    expect(screen.getByLabelText('Recipient email')).toHaveAttribute(
        'aria-invalid',
        'true',
    );
    expect(screen.getByRole('dialog')).toHaveTextContent('Check this email.');
    expect(screen.getByRole('dialog')).toHaveTextContent(
        'Try this request again.',
    );
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    expect(calls.post.mock.calls[1][1].idempotency_key).toBe(first);
    act(() => calls.post.mock.calls[1][2].onSuccess());
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    expect(calls.post.mock.calls[2][1].idempotency_key).not.toBe(first);
});

it('hides sending for auditors and blocks an open form when permission is removed', () => {
    const { rerender } = render(
        <ContactStatementEmail statement={statement()} canSend />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    rerender(<ContactStatementEmail statement={statement()} canSend={false} />);
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(
        screen.queryByRole('button', { name: /Send/ }),
    ).not.toBeInTheDocument();
    expect(calls.post).not.toHaveBeenCalled();
});

it('keeps an empty recipient disabled instead of using the historical email address', () => {
    render(
        <ContactStatementEmail
            statement={statement({ recipient_email: null })}
            canSend
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    expect(screen.getByLabelText('Recipient email')).toHaveValue('');
    expect(screen.getByRole('button', { name: 'Send PDF' })).toBeDisabled();
});

it.each(['queued', 'sending'] as const)(
    'blocks duplicate sends and polls only the statement while %s',
    (status) => {
        vi.useFakeTimers();
        const { rerender } = render(
            <ContactStatementEmail
                statement={statement({
                    deliveries: [delivery({ status, sent_at: null })],
                })}
                canSend
            />,
        );
        expect(
            screen.getByRole('button', { name: 'Send again' }),
        ).toBeDisabled();
        act(() => vi.advanceTimersByTime(5000));
        expect(calls.reload).toHaveBeenCalledWith({ only: ['statement'] });
        rerender(
            <ContactStatementEmail
                statement={statement({ deliveries: [delivery()] })}
                canSend
            />,
        );
        calls.reload.mockClear();
        act(() => vi.advanceTimersByTime(10000));
        expect(calls.reload).not.toHaveBeenCalled();
        expect(
            screen.getByRole('button', { name: 'Send again' }),
        ).toBeEnabled();
    },
);

it('shows failed history and requires an intentional resend with the saved period identified', () => {
    render(
        <ContactStatementEmail
            statement={statement({
                deliveries: [
                    delivery({
                        status: 'failed',
                        sent_at: null,
                        last_error:
                            'Check with the recipient before sending again.',
                    }),
                ],
            })}
            canSend
        />,
    );
    expect(
        screen.getByRole('list', { name: 'Statement email history' }),
    ).toHaveTextContent('Delivery not confirmed');
    expect(screen.getByRole('status')).toHaveTextContent(
        'Check with the recipient',
    );
    expect(calls.post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Send again' }));
    expect(screen.getByRole('dialog')).toHaveTextContent('new send request');
    expect(screen.getByRole('dialog')).toHaveTextContent('1 Nov 2026');
});
