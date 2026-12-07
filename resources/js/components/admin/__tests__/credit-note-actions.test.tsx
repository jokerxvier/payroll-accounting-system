import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { creditNote } from '@/components/admin/__tests__/credit-note-fixtures';
import { CreditNoteActions } from '@/components/admin/credit-note-actions';
import CreditNoteShow from '@/pages/admin/accounting/credit-notes/show';

const calls = vi.hoisted(() => ({
    formPost: vi.fn(),
    post: vi.fn(),
    reload: vi.fn(),
}));
vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
            <a {...props}>{children}</a>
        ),
        router: { post: calls.post, reload: calls.reload },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, set] = useState(initial);

            return {
                data,
                errors: {},
                processing: false,
                clearErrors: vi.fn(),
                setData: (key: string, value: unknown) =>
                    set((previous) => ({ ...previous, [key]: value })),
                post: (url: string, options: unknown) =>
                    calls.formPost(url, data, options),
            };
        },
    };
});

beforeEach(() => {
    calls.formPost.mockClear();
    calls.post.mockClear();
    calls.reload.mockClear();
});
afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

it('approves only after confirmation and submits the reviewed revision', () => {
    render(
        <CreditNoteActions
            credit_note={creditNote()}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Approve & Issue' }));
    const dialog = screen.getByRole('dialog');
    expect(dialog).toHaveTextContent('No cash refund is recorded.');
    fireEvent.click(
        within(dialog).getByRole('button', { name: 'Approve & Issue' }),
    );
    expect(calls.post).toHaveBeenCalledWith(
        '/admin/credit-notes/8/approve',
        { revision: 4 },
        expect.anything(),
    );
});

it('restricts manual use to the smaller available credit and invoice balance', () => {
    const credit = creditNote({
        status: 'approved',
        can: {
            ...creditNote().can,
            approve: false,
            update: false,
            allocate: true,
        },
    });
    render(
        <CreditNoteActions
            credit_note={credit}
            eligible_invoices={[
                {
                    id: 22,
                    number: 'INV-2026-00022',
                    issue_date: '2026-11-01',
                    balance_due_centavos: 1500,
                },
            ]}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Use credit' }));
    fireEvent.change(screen.getByLabelText('Amount to use (AED)'), {
        target: { value: '15.01' },
    });
    expect(screen.getByRole('button', { name: 'Apply credit' })).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Amount to use (AED)'), {
        target: { value: '15.00' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Apply credit' }));
    expect(calls.formPost).toHaveBeenCalledWith(
        '/admin/credit-notes/8/allocate',
        {
            invoice_id: 22,
            amount_centavos: 1500,
            allocation_date: '2026-11-26',
            revision: 4,
        },
        expect.anything(),
    );
});

it('keeps a stale approval refusal visible in the open confirmation', () => {
    render(
        <CreditNoteActions
            credit_note={creditNote()}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Approve & Issue' }));
    fireEvent.click(
        within(screen.getByRole('dialog')).getByRole('button', {
            name: 'Approve & Issue',
        }),
    );
    act(() => {
        calls.post.mock.calls[0][2].onError({
            revision: 'This credit note changed. Review its latest amounts.',
        });
        calls.post.mock.calls[0][2].onFinish();
    });
    expect(
        within(screen.getByRole('dialog')).getByText(
            'This credit note changed. Review its latest amounts.',
        ),
    ).toBeInTheDocument();
});

it('defaults an application date to the later credit or target invoice date', () => {
    render(
        <CreditNoteActions
            credit_note={creditNote({
                status: 'approved',
                can: { ...creditNote().can, allocate: true },
            })}
            eligible_invoices={[
                {
                    id: 22,
                    number: 'INV-22',
                    issue_date: '2026-11-27',
                    balance_due_centavos: 5000,
                },
            ]}
            today="2026-11-25"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Use credit' }));
    fireEvent.change(screen.getByLabelText('Amount to use (AED)'), {
        target: { value: '10.00' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Apply credit' }));
    expect(calls.formPost.mock.calls[0][1]).toMatchObject({
        allocation_date: '2026-11-27',
    });
});

it('defaults cancellation and reversal dates no earlier than known credit activity', () => {
    render(
        <CreditNoteShow
            credit_note={creditNote({
                status: 'approved',
                issue_date: '2026-11-24',
                can: {
                    ...creditNote().can,
                    void: true,
                    reverse_allocation: true,
                },
                allocations: [
                    {
                        id: 3,
                        invoice_id: 22,
                        invoice_number: 'INV-22',
                        allocation_date: '2026-11-26',
                        reversal_date: null,
                        amount_centavos: 1000,
                    },
                    {
                        id: 4,
                        invoice_id: 23,
                        invoice_number: 'INV-23',
                        allocation_date: '2026-11-26',
                        reversal_date: '2026-11-27',
                        amount_centavos: 500,
                    },
                ],
            })}
            eligible_invoices={[]}
            today="2026-11-25"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Void credit note' }));
    fireEvent.change(screen.getByLabelText('Cancellation reason'), {
        target: { value: 'Duplicate credit' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm void' }));
    expect(calls.formPost.mock.calls[0][1]).toMatchObject({
        void_date: '2026-11-27',
    });
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    fireEvent.click(
        screen.getByRole('button', {
            name: 'Reverse credit applied to INV-22',
        }),
    );
    fireEvent.change(screen.getByLabelText('Reason for reversal'), {
        target: { value: 'Wrong invoice' },
    });
    fireEvent.click(
        screen.getByRole('button', { name: 'Reverse application' }),
    );
    expect(calls.formPost.mock.calls[1][1]).toMatchObject({
        reversal_date: '2026-11-27',
    });
});

it('captures the latest revision when opening another action after a page update', () => {
    const credit = creditNote({
        status: 'approved',
        can: { ...creditNote().can, send: true },
    });
    const view = render(
        <CreditNoteActions
            credit_note={credit}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    view.rerender(
        <CreditNoteActions
            credit_note={{ ...credit, revision: 5 }}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    expect(calls.formPost.mock.calls[0][1]).toMatchObject({ revision: 5 });
});

it('allows reversing active applications even when no unused credit remains', () => {
    render(
        <CreditNoteShow
            credit_note={creditNote({
                status: 'approved',
                available_centavos: 0,
                allocated_centavos: 2100,
                can: {
                    ...creditNote().can,
                    update: false,
                    approve: false,
                    reverse_allocation: true,
                },
                allocations: [
                    {
                        id: 3,
                        invoice_id: 22,
                        invoice_number: 'INV-22',
                        allocation_date: '2026-11-20',
                        reversal_date: null,
                        amount_centavos: 2100,
                    },
                    {
                        id: 4,
                        invoice_id: 23,
                        invoice_number: 'INV-23',
                        allocation_date: '2026-11-20',
                        reversal_date: '2026-11-22',
                        amount_centavos: 500,
                    },
                ],
            })}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    expect(
        screen.queryByRole('button', {
            name: 'Reverse credit applied to INV-23',
        }),
    ).not.toBeInTheDocument();
    fireEvent.click(
        screen.getByRole('button', {
            name: 'Reverse credit applied to INV-22',
        }),
    );
    expect(
        screen.getByRole('button', { name: 'Reverse application' }),
    ).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Reason for reversal'), {
        target: { value: 'Applied to the wrong invoice' },
    });
    fireEvent.click(
        screen.getByRole('button', { name: 'Reverse application' }),
    );
    expect(calls.formPost).toHaveBeenCalledWith(
        '/admin/credit-notes/8/allocations/3/reverse',
        {
            revision: 4,
            reversal_date: '2026-11-26',
            reason: 'Applied to the wrong invoice',
        },
        expect.anything(),
    );
});

it('shows a failed email with a clear new-attempt action', () => {
    render(
        <CreditNoteShow
            credit_note={creditNote({
                status: 'approved',
                can: { ...creditNote().can, send: true },
                latest_delivery: {
                    status: 'failed',
                    recipient: 'payer@example.com',
                    queued_at: null,
                    sent_at: null,
                    failed_at: '2026-11-26T10:00:00Z',
                    last_error: 'Mail delivery is temporarily unavailable.',
                },
            })}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    expect(screen.getByText('Email delivery failed')).toBeInTheDocument();
    expect(
        screen.getByText(/Mail delivery is temporarily unavailable/),
    ).toBeInTheDocument();
    expect(screen.getByText(/Open Send by email again/)).toBeInTheDocument();
    expect(calls.reload).not.toHaveBeenCalled();
});

it('refreshes queued email status and stops after delivery completes', () => {
    vi.useFakeTimers();
    const pending = creditNote({
        latest_delivery: {
            status: 'queued',
            recipient: 'payer@example.com',
            queued_at: '2026-11-26T10:00:00Z',
            sent_at: null,
            failed_at: null,
            last_error: null,
        },
    });
    const view = render(
        <CreditNoteShow
            credit_note={pending}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    act(() => {
        vi.advanceTimersByTime(5000);
    });
    expect(calls.reload).toHaveBeenCalledWith({ only: ['credit_note'] });
    view.rerender(
        <CreditNoteShow
            credit_note={{
                ...pending,
                latest_delivery: {
                    ...pending.latest_delivery!,
                    status: 'sent',
                },
            }}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    act(() => {
        vi.advanceTimersByTime(10000);
    });
    expect(calls.reload).toHaveBeenCalledTimes(1);
    expect(screen.getByText('Email sent')).toBeInTheDocument();
});

it('requires a reason for cancellation and includes its business date', () => {
    render(
        <CreditNoteActions
            credit_note={creditNote({
                status: 'approved',
                can: { ...creditNote().can, void: true },
            })}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Void credit note' }));
    expect(screen.getByRole('button', { name: 'Confirm void' })).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Cancellation reason'), {
        target: { value: 'Correction was entered twice' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm void' }));
    expect(calls.formPost).toHaveBeenCalledWith(
        '/admin/credit-notes/8/void',
        {
            void_date: '2026-11-26',
            reason: 'Correction was entered twice',
            revision: 4,
        },
        expect.anything(),
    );
});

it('creates a valid send intent on local HTTP without randomUUID', () => {
    vi.stubGlobal('crypto', {
        getRandomValues: crypto.getRandomValues.bind(crypto),
    });
    render(
        <CreditNoteActions
            credit_note={creditNote({
                status: 'approved',
                can: { ...creditNote().can, send: true },
            })}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    expect(calls.formPost.mock.calls[0][1].idempotency_key).toMatch(
        /^[\da-f]{8}-[\da-f]{4}-4[\da-f]{3}-[89ab][\da-f]{3}-[\da-f]{12}$/,
    );
});

it('retains the same email intent key for retries and creates a new key for an intentional resend', () => {
    const uuid = vi
        .spyOn(crypto, 'randomUUID')
        .mockReturnValueOnce('00000000-0000-4000-8000-000000000001')
        .mockReturnValueOnce('00000000-0000-4000-8000-000000000002');
    render(
        <CreditNoteActions
            credit_note={creditNote({
                status: 'approved',
                can: { ...creditNote().can, send: true },
            })}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    expect(calls.formPost.mock.calls[0][1]).toEqual(
        calls.formPost.mock.calls[1][1],
    );
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send by email' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send PDF' }));
    expect(calls.formPost.mock.calls[2][1]).toMatchObject({
        email: 'payer@example.com',
        revision: 4,
        idempotency_key: '00000000-0000-4000-8000-000000000002',
    });
    uuid.mockRestore();
});

it('keeps issued records read-only for auditors while exposing permitted PDF and dated use history', () => {
    render(
        <CreditNoteShow
            credit_note={creditNote({
                status: 'approved',
                can: {
                    update: false,
                    approve: false,
                    allocate: false,
                    void: false,
                    download: true,
                    send: false,
                },
                allocations: [
                    {
                        id: 3,
                        invoice_id: 22,
                        invoice_number: 'INV-22',
                        allocation_date: '2026-11-20',
                        reversal_date: '2026-11-26',
                        amount_centavos: 1000,
                    },
                ],
            })}
            eligible_invoices={[]}
            today="2026-11-26"
        />,
    );

    for (const name of [
        'Approve & Issue',
        'Use credit',
        'Void credit note',
        'Send by email',
    ]) {
        expect(screen.queryByRole('button', { name })).not.toBeInTheDocument();
    }

    expect(
        screen.queryByRole('link', { name: 'Edit draft' }),
    ).not.toBeInTheDocument();
    expect(
        screen.getByRole('link', { name: 'Download PDF' }),
    ).toBeInTheDocument();
    expect(screen.getByText('Reversed 2026-11-26')).toBeInTheDocument();
    expect(screen.getAllByText(/AED\s21.00/).length).toBeGreaterThan(0);
});
