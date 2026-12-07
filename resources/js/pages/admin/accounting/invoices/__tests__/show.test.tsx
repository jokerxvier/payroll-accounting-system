import { act, fireEvent, render, screen } from '@testing-library/react';
import { toast } from 'sonner';
import { describe, expect, it, vi } from 'vitest';
import InvoiceShow from '@/pages/admin/accounting/invoices/show';
import type { InvoiceDetail } from '@/types';

const routerPost = vi.fn();
const writeText = vi.fn((text: string) => Promise.resolve(text));

// jsdom ships no clipboard, and the real browser has none either over plain
// http — which is the whole reason the hook carries a fallback.
Object.defineProperty(navigator, 'clipboard', {
    value: { writeText: (text: string) => writeText(text) },
    configurable: true,
});

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ href, children, ...rest }: React.ComponentProps<'a'>) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
        router: {
            post: (...args: unknown[]) => routerPost(...args),
        },
        usePage: () => ({ props: { auth: { user: null } } }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useState(initial);
            const [errors, setErrors] = useState<Record<string, string>>({});
            const [processing, setProcessing] = useState(false);

            return {
                data,
                errors,
                processing,
                setData: (key: keyof T, value: T[keyof T]) =>
                    setData((previous) => ({ ...previous, [key]: value })),
                clearErrors: () => setErrors({}),
                post: (url: string, options: { onSuccess?: () => void }) => {
                    setProcessing(true);
                    routerPost(url, data, {
                        ...options,
                        onError: (next: Record<string, string>) =>
                            setErrors(next),
                        onFinish: () => setProcessing(false),
                    });
                },
            };
        },
    };
});

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

function invoice(overrides: Partial<InvoiceDetail> = {}): InvoiceDetail {
    return {
        id: 7,
        type: 'sales',
        number: 'INV-2026-00007',
        is_recurring: false,
        reference: null,
        contact_name: 'Dela Cruz Family',
        issue_date: '2026-08-01',
        due_date: '2026-08-16',
        status: 'approved',
        total_centavos: 500_000,
        amount_paid_centavos: 0,
        balance_due_centavos: 500_000,
        is_vat_inclusive: false,
        vatable_sales_centavos: 500_000,
        vat_exempt_sales_centavos: 0,
        zero_rated_sales_centavos: 0,
        vat_centavos: 0,
        notes: null,
        terms: null,
        approved_at: '2026-08-01T02:00:00+00:00',
        sent_at: null,
        sent_to: null,
        pay_url: null,
        voided_at: null,
        void_reason: null,
        contact: {
            id: 3,
            name: 'Dela Cruz Family',
            tin: null,
            email: 'family@example.test',
            address: null,
        },
        journal_entry: null,
        lines: [],
        payments: [],
        can: {
            update: false,
            delete: false,
            approve: false,
            void: true,
            print: true,
            send: true,
            ...(overrides.can ?? {}),
        },
        ...overrides,
    };
}

function renderShow(overrides: Partial<InvoiceDetail> = {}): void {
    routerPost.mockClear();
    writeText.mockClear();
    vi.mocked(toast.error).mockClear();
    vi.mocked(toast.success).mockClear();
    render(<InvoiceShow invoice={invoice(overrides)} />);
}

function openSendDialog(): void {
    fireEvent.click(screen.getByRole('button', { name: /send by email/i }));
}

describe('void and reissue', () => {
    it('opens the review page only when the invoice is eligible', () => {
        renderShow({ can: { ...invoice().can, reissue: true } });

        expect(
            screen.getByRole('link', { name: 'Void & Reissue' }),
        ).toHaveAttribute('href', '/admin/invoices/7/reissue');
        expect(routerPost).not.toHaveBeenCalled();
    });

    it('hides the action when the server denies it', () => {
        renderShow({ can: { ...invoice().can, reissue: false } });

        expect(
            screen.queryByRole('link', { name: 'Void & Reissue' }),
        ).not.toBeInTheDocument();
    });

    it('links a voided original to its replacement', () => {
        renderShow({
            status: 'voided',
            reissue_replacement: {
                id: 8,
                number: 'INV-2026-00008',
                status: 'draft',
            },
            void_reason: 'Incorrect tuition amount',
            can: { ...invoice().can, void: false, send: false },
        });

        expect(
            screen.getByText('This invoice has been replaced'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'INV-2026-00008' }),
        ).toHaveAttribute('href', '/admin/invoices/8');
        expect(
            screen.getByText('Reason: Incorrect tuition amount'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Copy pay link' }),
        ).not.toBeInTheDocument();
    });

    it('links the replacement to the original and requires approval before sending', () => {
        renderShow({
            status: 'draft',
            reissue_source: {
                id: 6,
                number: 'INV-2026-00006',
                status: 'voided',
            },
            reissue_reason: 'Incorrect tuition amount',
            can: { ...invoice().can, update: true, approve: true, void: false },
        });

        expect(screen.getByText('Replacement invoice')).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'INV-2026-00006' }),
        ).toHaveAttribute('href', '/admin/invoices/6');
        expect(
            screen.getByText(/Review this draft and approve it before/),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Approve' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Send by email' }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Copy pay link' }),
        ).not.toBeInTheDocument();
    });

    it('offers sending after the replacement is approved', () => {
        renderShow({
            reissue_source: {
                id: 6,
                number: 'INV-2026-00006',
                status: 'voided',
            },
        });

        expect(
            screen.getByRole('button', { name: 'Send by email' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(/Review this draft and approve it before/),
        ).not.toBeInTheDocument();
    });

    it('keeps each reason with its own link when a replacement is reissued again', () => {
        renderShow({
            status: 'voided',
            reissue_source: {
                id: 6,
                number: 'INV-2026-00006',
                status: 'voided',
            },
            reissue_replacement: {
                id: 8,
                number: 'INV-2026-00008',
                status: 'draft',
            },
            reissue_reason: 'Incorrect original amount',
            void_reason: 'Correct the due date',
            can: { ...invoice().can, void: false, send: false },
        });

        const incoming = screen.getByText('Replacement invoice').parentElement;
        const outgoing = screen.getByText(
            'This invoice has been replaced',
        ).parentElement;
        expect(incoming).toHaveTextContent('Reason: Incorrect original amount');
        expect(incoming).not.toHaveTextContent('Reason: Correct the due date');
        expect(outgoing).toHaveTextContent('Reason: Correct the due date');
        expect(outgoing).not.toHaveTextContent(
            'Reason: Incorrect original amount',
        );
    });
});

describe('customer credit presentation', () => {
    it('shows cash, applied credit and remaining debt separately in the invoice currency', () => {
        renderShow({
            currency: 'AED',
            currency_display: 'code',
            amount_paid_centavos: 100_000,
            amount_credited_centavos: 150_000,
            balance_due_centavos: 250_000,
            available_customer_credit_centavos: 25_000,
            credit_notes: [
                {
                    id: 8,
                    number: 'CN-2026-00008',
                    status: 'approved',
                    issue_date: '2026-11-26',
                    total_centavos: 175_000,
                },
            ],
            can: { ...invoice().can, create_credit_note: true },
        });

        for (const [label, amount] of [
            ['Cash paid', 'AED 1,000.00'],
            ['Credit applied', 'AED 1,500.00'],
            ['Balance due', 'AED 2,500.00'],
            ['Available customer credit', 'AED 250.00'],
        ]) {
            expect(screen.getByText(label).parentElement).toHaveTextContent(
                amount,
            );
        }

        expect(
            screen.getByRole('link', { name: 'Add Credit Note' }),
        ).toHaveAttribute(
            'href',
            '/admin/credit-notes/create?source_invoice_id=7',
        );
        expect(
            screen.getByRole('link', { name: 'CN-2026-00008' }),
        ).toHaveAttribute('href', '/admin/credit-notes/8');
    });

    it('hides creation when the server denies permission', () => {
        renderShow({ can: { ...invoice().can, create_credit_note: false } });
        expect(
            screen.queryByRole('link', { name: 'Add Credit Note' }),
        ).not.toBeInTheDocument();
    });

    it('does not expose customer credits on supplier bills', () => {
        renderShow({
            type: 'purchase',
            can: { ...invoice().can, create_credit_note: true },
        });
        expect(
            screen.queryByRole('link', { name: 'Add Credit Note' }),
        ).not.toBeInTheDocument();
        expect(screen.queryByText('Credit applied')).not.toBeInTheDocument();
    });
});

describe('sending an invoice by email', () => {
    it('offers the action only when the server says it is allowed', () => {
        renderShow({
            can: {
                update: false,
                delete: false,
                approve: false,
                void: false,
                print: true,
                send: false,
            },
        });

        expect(
            screen.queryByRole('button', { name: /send by email/i }),
        ).not.toBeInTheDocument();
    });

    /*
     * The dialog is the whole point of the feature: an invoice must not leave
     * the building on a single click, because the address is the thing most
     * likely to be wrong.
     */
    it('asks before sending anything', () => {
        renderShow();

        openSendDialog();

        expect(screen.getByText(/Send INV-2026-00007/)).toBeInTheDocument();
        expect(routerPost).not.toHaveBeenCalled();
    });

    it('fills the address from the customer on file', () => {
        renderShow();

        openSendDialog();

        expect(
            (screen.getByLabelText('Send to') as HTMLInputElement).value,
        ).toBe('family@example.test');
    });

    it('posts the address to the send route', () => {
        renderShow();

        openSendDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Send invoice' }));

        expect(routerPost).toHaveBeenCalledTimes(1);
        expect(routerPost.mock.calls[0][0]).toBe('/admin/invoices/7/send');
        expect(routerPost.mock.calls[0][1]).toEqual({
            email: 'family@example.test',
            intent: 'initial',
        });
    });

    it('sends the edited address, not the one it was seeded with', () => {
        renderShow();

        openSendDialog();
        fireEvent.change(screen.getByLabelText('Send to'), {
            target: { value: 'lola@example.test' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Send invoice' }));

        expect(routerPost.mock.calls[0][1]).toEqual({
            email: 'lola@example.test',
            intent: 'initial',
        });
    });

    it('will not send to an empty box', () => {
        renderShow({ contact: null });

        openSendDialog();

        expect(
            screen.getByRole('button', { name: 'Send invoice' }),
        ).toBeDisabled();
        expect(routerPost).not.toHaveBeenCalled();
    });

    it('names the gap when the customer has no address on file', () => {
        renderShow({
            contact: {
                id: 3,
                name: 'Dela Cruz Family',
                tin: null,
                email: null,
                address: null,
            },
        });

        openSendDialog();

        expect(
            screen.getByText(
                /No email address is saved|has no email address on file/i,
            ),
        ).toBeInTheDocument();
    });
});

/*
 * A refusal has to land where the operator is looking. The server sends
 * anything typing can fix as a validation error on `email`, which both keeps
 * the dialog open and gives the message a place under the box it is about.
 */
/*
 * The copy button did nothing at all, for two independent reasons, and the
 * first hid the second: the page read `flash.payLink`, which nothing ever set,
 * and returned early — so it never reached `navigator.clipboard`, which does
 * not exist over plain http anyway.
 */
describe('copying the pay link', () => {
    /** The link the server hands back on the re-rendered invoice. */
    const LINK = 'http://payroll-system.test/schools/demo/pay/tok123';

    function clickCopy(): void {
        fireEvent.click(screen.getByRole('button', { name: /copy pay link/i }));
    }

    /** Fire the onSuccess Inertia would call, with the re-rendered page. */
    function respondWith(payUrl: string | null): void {
        const options = routerPost.mock.calls[0][2] as {
            onSuccess: (page: unknown) => void;
            onFinish: () => void;
        };

        act(() => {
            options.onSuccess({
                props: { invoice: invoice({ pay_url: payUrl }) },
            });
            options.onFinish();
        });
    }

    it('posts to the pay-link route', () => {
        renderShow();

        clickCopy();

        expect(routerPost).toHaveBeenCalledTimes(1);
        expect(routerPost.mock.calls[0][0]).toBe('/admin/invoices/7/pay-link');
    });

    it('reads the link off the invoice, not off a flash', () => {
        renderShow();

        clickCopy();
        respondWith(LINK);

        expect(writeText).toHaveBeenCalledWith(LINK);
    });

    it('confirms the copy so the button is not silent', async () => {
        renderShow();

        clickCopy();
        respondWith(LINK);
        await act(async () => {});

        expect(toast.success).toHaveBeenCalledWith(
            'Pay link copied',
            expect.objectContaining({ description: LINK }),
        );
    });

    it('says so when the link could not be built', () => {
        renderShow();

        clickCopy();
        respondWith(null);

        expect(toast.error).toHaveBeenCalledWith(
            'The pay link could not be built.',
        );
        expect(writeText).not.toHaveBeenCalled();
    });

    it('shows the link on the page once it exists', () => {
        // The clipboard can refuse for reasons the operator cannot act on, so
        // the link has to be somewhere it can be selected by hand.
        renderShow({ pay_url: LINK });

        expect(screen.getByTestId('pay-link')).toHaveTextContent(LINK);
    });

    it('shows no pay link block before one is minted', () => {
        renderShow();

        expect(screen.queryByTestId('pay-link')).not.toBeInTheDocument();
    });
});

describe('when the send is refused', () => {
    /** Fire the onError Inertia would call, with the server's error bag. */
    function failWith(errors: Record<string, string>): void {
        const options = routerPost.mock.calls[0][2] as {
            onError: (errors: Record<string, string>) => void;
            onFinish: () => void;
        };

        act(() => {
            options.onError(errors);
            options.onFinish();
        });
    }

    function attemptSend(): void {
        renderShow();
        openSendDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Send invoice' }));
    }

    it('shows the reason under the address, not somewhere else', () => {
        attemptSend();

        failWith({
            email: 'Dela Cruz Family has no email address on file. Type one to send this invoice.',
        });

        expect(
            screen.getByText(
                /No email address is saved|has no email address on file/i,
            ),
        ).toBeInTheDocument();
    });

    it('keeps the dialog open so the address can be corrected', () => {
        attemptSend();

        failWith({ email: 'The email must be a valid email address.' });

        expect(screen.getByLabelText('Send to')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Send invoice' }),
        ).toBeInTheDocument();
    });

    it('marks the box itself as the problem', () => {
        attemptSend();

        failWith({ email: 'The email must be a valid email address.' });

        expect(screen.getByLabelText('Send to')).toHaveAttribute(
            'aria-invalid',
            'true',
        );
    });

    it('drops the complaint once the address changes', () => {
        // It was about what was in the box. That stops being true the moment
        // the box does, and a stale error under a corrected address reads as
        // a second failure.
        attemptSend();

        failWith({ email: 'The email must be a valid email address.' });
        fireEvent.change(screen.getByLabelText('Send to'), {
            target: { value: 'fixed@example.test' },
        });

        expect(
            screen.queryByText(/must be a valid email address/i),
        ).not.toBeInTheDocument();
    });

    it('starts clean when the dialog is opened again', () => {
        attemptSend();
        failWith({ email: 'The email must be a valid email address.' });

        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
        openSendDialog();

        expect(
            screen.queryByText(/must be a valid email address/i),
        ).not.toBeInTheDocument();
    });

    it('keeps submission failures visible in the dialog', () => {
        attemptSend();

        failWith({ send: 'The email service could not confirm this request.' });

        expect(
            screen.getByText(
                'The email service could not confirm this request.',
            ),
        ).toBeInTheDocument();
    });

    it('does not also toast when the message is already on screen', () => {
        // The same complaint in two places, one of which disappears on a
        // timer, is worse than one that stays put.
        attemptSend();

        failWith({ email: 'The email must be a valid email address.' });

        expect(toast.error).not.toHaveBeenCalled();
    });
});

describe('an invoice that has already been sent', () => {
    const sent = {
        status: 'sent' as const,
        sent_at: '2026-09-03T06:15:00+00:00',
        sent_to: 'lola@example.test',
    };

    it('offers a re-send rather than a first send', () => {
        renderShow(sent);

        expect(
            screen.getByRole('button', { name: /resend invoice/i }),
        ).toBeInTheDocument();
    });

    /*
     * The address it last went to beats the one on file: a re-send usually
     * follows a correction, and retyping the correction every time invites
     * the original typo back.
     */
    it('defaults to the address it last went to', () => {
        renderShow(sent);

        fireEvent.click(
            screen.getByRole('button', { name: /resend invoice/i }),
        );

        expect(
            (screen.getByLabelText('Send to') as HTMLInputElement).value,
        ).toBe('lola@example.test');
    });

    it('shows where and when it went, which is what a dispute needs', () => {
        renderShow(sent);

        expect(
            // 'Sept', not 'Sep' — that is what en-GB's CLDR data gives for
            // September, and the regex tolerates both so the assertion does
            // not hinge on an ICU detail.
            screen.getByText(
                /Send requested to lola@example\.test on 3 Sept? 2026/,
            ),
        ).toBeInTheDocument();
    });

    it('does not claim delivery for a historical send record without a recipient', () => {
        renderShow({ ...sent, sent_to: null });

        expect(
            screen.getByText(
                /Historical send record:.*No recipient was recorded/,
            ),
        ).toBeInTheDocument();
        expect(screen.queryByText(/Send requested to/)).not.toBeInTheDocument();
    });
});
