import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { InvoiceEmailDialog } from '@/components/admin/invoice-email-dialog';
import type { InvoiceEmailTarget } from '@/components/admin/invoice-email-dialog';
import { CurrencyProvider } from '@/contexts/currency-context';

const calls = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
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
                        Object.fromEntries(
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

const invoice: InvoiceEmailTarget = {
    id: 12,
    number: 'INV-2026-00012',
    total_centavos: 123400,
    currency: 'AED',
    sent_at: null,
    sent_to: null,
    contact: { name: 'Amina Khan', email: 'amina@example.test' },
};

beforeEach(() => vi.clearAllMocks());

describe('InvoiceEmailDialog', () => {
    it('prefills the recipient and sends only after the user submits', () => {
        const close = vi.fn();
        render(
            <InvoiceEmailDialog invoice={invoice} open onOpenChange={close} />,
        );
        expect(screen.getByRole('textbox', { name: 'Send to' })).toHaveValue(
            'amina@example.test',
        );
        expect(calls.post).not.toHaveBeenCalled();
        fireEvent.change(screen.getByRole('textbox', { name: 'Send to' }), {
            target: { value: 'billing@example.test' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Send invoice' }));
        expect(calls.post).toHaveBeenCalledWith(
            '/admin/invoices/12/send',
            { email: 'billing@example.test', intent: 'initial' },
            expect.objectContaining({ preserveScroll: true }),
        );
        expect(screen.getByRole('button', { name: 'Sending…' })).toBeDisabled();
        expect(close).not.toHaveBeenCalled();
        act(() => calls.post.mock.calls[0][2].onSuccess());
        expect(close).toHaveBeenCalledWith(false);
    });

    it('requires an address when the contact has none', () => {
        render(
            <InvoiceEmailDialog
                invoice={{
                    ...invoice,
                    contact: { name: 'Amina Khan', email: null },
                }}
                open
                onOpenChange={vi.fn()}
            />,
        );
        expect(
            screen.getByRole('button', { name: 'Send invoice' }),
        ).toBeDisabled();
        expect(
            screen.getByText(/No email address is saved/),
        ).toBeInTheDocument();
    });

    it('distinguishes deliberate resends from initial requests', () => {
        render(
            <InvoiceEmailDialog
                invoice={{
                    ...invoice,
                    sent_at: '2026-11-20T10:00:00Z',
                    sent_to: 'previous@example.test',
                }}
                open
                onOpenChange={vi.fn()}
            />,
        );
        expect(screen.getByRole('textbox', { name: 'Send to' })).toHaveValue(
            'previous@example.test',
        );
        fireEvent.click(screen.getByRole('button', { name: 'Resend invoice' }));
        expect(calls.post.mock.calls[0][1]).toEqual({
            email: 'previous@example.test',
            intent: 'resend',
        });
    });

    it('keeps errors and the recipient visible when delivery handoff fails', () => {
        const close = vi.fn();
        render(
            <InvoiceEmailDialog invoice={invoice} open onOpenChange={close} />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Send invoice' }));
        act(() =>
            calls.post.mock.calls[0][2].onError({
                send: 'Email could not be queued. Try again.',
            }),
        );
        expect(
            screen.getByText('Email could not be queued. Try again.'),
        ).toBeInTheDocument();
        expect(screen.getByRole('textbox', { name: 'Send to' })).toHaveValue(
            'amina@example.test',
        );
        expect(
            screen.getByRole('button', { name: 'Send invoice' }),
        ).toBeEnabled();
        expect(close).not.toHaveBeenCalled();
    });

    it('uses the current organisation currency for legacy invoice props', () => {
        render(
            <CurrencyProvider value={{ code: 'AED', display: 'code' }}>
                <InvoiceEmailDialog
                    invoice={{ ...invoice, currency: undefined }}
                    open
                    onOpenChange={vi.fn()}
                />
            </CurrencyProvider>,
        );
        expect(screen.getByText(/AED.*1,234\.00/)).toBeInTheDocument();
        expect(screen.queryByText(/PHP/)).not.toBeInTheDocument();
    });

    it('associates a server validation error with the recipient field', () => {
        render(
            <InvoiceEmailDialog
                invoice={invoice}
                open
                onOpenChange={vi.fn()}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Send invoice' }));
        act(() =>
            calls.post.mock.calls[0][2].onError({
                email: 'Choose a valid recipient.',
            }),
        );
        const input = screen.getByRole('textbox', { name: 'Send to' });
        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveAccessibleDescription('Choose a valid recipient.');
        fireEvent.change(input, { target: { value: 'new@example.test' } });
        expect(
            screen.queryByText('Choose a valid recipient.'),
        ).not.toBeInTheDocument();
    });
});
