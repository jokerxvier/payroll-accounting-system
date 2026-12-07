import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import {
    creditNote,
    sourceInvoice,
} from '@/components/admin/__tests__/credit-note-fixtures';
import { CreditNoteForm } from '@/components/admin/credit-note-form';
import { creditNotePreview } from '@/components/admin/credit-note-preview';

const submitted = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
            <a {...props}>{children}</a>
        ),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, set] = useState(initial);

            return {
                data,
                errors: {},
                processing: false,
                setData: (key: string, value: unknown) =>
                    set((previous) => ({ ...previous, [key]: value })),
                post: (url: string) => submitted('post', url, data),
                put: (url: string) => submitted('put', url, data),
            };
        },
    };
});

beforeEach(() => submitted.mockClear());

it('reviews a replacement and requires its reason before atomically voiding the original', () => {
    render(
        <CreditNoteForm
            source_invoice={sourceInvoice}
            credit_note={creditNote({
                status: 'approved',
                issue_date: '2026-11-24',
            })}
            today="2026-11-30"
            reissuing
        />,
    );
    const submit = screen.getByRole('button', {
        name: 'Void & create replacement',
    });
    expect(submit).toBeDisabled();
    expect(screen.getByRole('link', { name: 'Cancel' })).toHaveAttribute(
        'href',
        '/admin/credit-notes/8',
    );
    expect(submitted).not.toHaveBeenCalled();
    fireEvent.change(screen.getByLabelText('Reason for reissuing'), {
        target: { value: 'Correct the credit amount' },
    });
    fireEvent.change(screen.getByLabelText('Credit amount (AED)'), {
        target: { value: '25.50' },
    });
    fireEvent.click(submit);
    expect(submitted).toHaveBeenCalledWith(
        'post',
        '/admin/credit-notes/8/reissue',
        expect.objectContaining({
            revision: 4,
            amount_centavos: 2550,
            issue_date: '2026-11-30',
            void_date: '2026-11-30',
            reissue_reason: 'Correct the credit amount',
            reason: 'Cancelled activity',
        }),
    );
});

it.each([
    { today: '2026-11-25', sourceDate: '2026-11-26', expected: '2026-11-26' },
    { today: '2026-11-26', sourceDate: '2026-11-25', expected: '2026-11-26' },
])(
    'defaults new drafts to the later of today and the source invoice date: $expected',
    ({ today, sourceDate, expected }) => {
        render(
            <CreditNoteForm
                source_invoice={{ ...sourceInvoice, issue_date: sourceDate }}
                today={today}
            />,
        );
        fireEvent.change(screen.getByLabelText('Credit amount (AED)'), {
            target: { value: '10.00' },
        });
        fireEvent.change(screen.getByLabelText('Reason'), {
            target: { value: 'Correction' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Save draft' }));
        expect(submitted.mock.calls[0][2]).toMatchObject({
            issue_date: expected,
        });
    },
);

it('preserves a saved draft issue date when today has moved on', () => {
    render(
        <CreditNoteForm
            source_invoice={sourceInvoice}
            credit_note={creditNote({ issue_date: '2026-11-24' })}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Save draft changes' }));
    expect(submitted.mock.calls[0][2]).toMatchObject({
        issue_date: '2026-11-24',
        revision: 4,
    });
});

it('saves exact minor units, source and issue date without editable accounting fields', () => {
    render(
        <CreditNoteForm source_invoice={sourceInvoice} today="2026-11-26" />,
    );
    fireEvent.change(screen.getByLabelText('Credit amount (AED)'), {
        target: { value: '0.29' },
    });
    expect(screen.getByRole('button', { name: 'Save draft' })).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Reason'), {
        target: { value: 'Fee correction' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Save draft' }));
    expect(submitted).toHaveBeenCalledWith(
        'post',
        '/admin/credit-notes',
        expect.objectContaining({
            source_invoice_id: 7,
            amount_centavos: 29,
            issue_date: '2026-11-26',
            reason: 'Fee correction',
            source_invoice_line_ids: [],
        }),
    );
    expect(screen.queryByLabelText(/account/i)).not.toBeInTheDocument();
    expect(submitted.mock.calls[0][2]).not.toHaveProperty('revision');
});

it('limits selected charges and refuses excessive credit or an empty selection', () => {
    render(
        <CreditNoteForm source_invoice={sourceInvoice} today="2026-11-26" />,
    );
    fireEvent.click(
        screen.getByRole('button', { name: 'Review original charges' }),
    );
    fireEvent.click(screen.getByLabelText('Choose specific charges'));
    fireEvent.click(screen.getByLabelText('Tuition'));
    fireEvent.change(screen.getByLabelText('Credit amount (AED)'), {
        target: { value: '31.00' },
    });
    fireEvent.change(screen.getByLabelText('Reason'), {
        target: { value: 'Activity cancelled' },
    });
    expect(screen.getByRole('button', { name: 'Save draft' })).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Credit amount (AED)'), {
        target: { value: '30.00' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Save draft' }));
    expect(submitted).toHaveBeenLastCalledWith(
        'post',
        '/admin/credit-notes',
        expect.objectContaining({
            amount_centavos: 3000,
            source_invoice_line_ids: [12],
        }),
    );
    fireEvent.click(screen.getByLabelText('Activity'));
    expect(screen.getByText('Select at least one charge.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Save draft' })).toBeDisabled();
});

it('includes the reviewed draft revision when saving changes', () => {
    render(
        <CreditNoteForm
            source_invoice={sourceInvoice}
            credit_note={creditNote()}
            today="2026-11-26"
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Save draft changes' }));
    expect(submitted).toHaveBeenCalledWith(
        'put',
        '/admin/credit-notes/8',
        expect.objectContaining({ revision: 4, amount_centavos: 2100 }),
    );
});

it('keeps proportional estimates exact in minor units with deterministic rounding', () => {
    const lines = [3, 1, 2].map((id) => ({
        id,
        description: `Line ${id}`,
        remaining_net_centavos: 100,
        remaining_tax_centavos: 0,
    }));
    expect(Object.fromEntries(creditNotePreview(2, lines))).toEqual({
        1: 1,
        2: 1,
        3: 0,
    });
    expect(
        [...creditNotePreview(29, sourceInvoice.lines).values()].reduce(
            (a, b) => a + b,
            0,
        ),
    ).toBe(29);
    expect(creditNotePreview(15001, sourceInvoice.lines).size).toBe(0);
});
