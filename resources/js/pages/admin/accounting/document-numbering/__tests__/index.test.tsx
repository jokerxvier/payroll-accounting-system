import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import DocumentNumberingIndex from '@/pages/admin/accounting/document-numbering';

const calls = vi.hoisted(() => ({ patch: vi.fn(), get: vi.fn() }));
vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        router: { get: calls.get },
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
                patch: (url: string, options: unknown) =>
                    calls.patch(url, data, options),
            };
        },
    };
});

it('previews and saves only the selected organisation document series', () => {
    render(
        <DocumentNumberingIndex
            year={2026}
            series={[
                {
                    type: 'credit_note',
                    label: 'Credit notes',
                    prefix: 'CN',
                    padding: 5,
                    reset_annually: true,
                    next_number: 8,
                    year: 2026,
                },
            ]}
        />,
    );
    expect(screen.getByText('CN-2026-00008')).toBeInTheDocument();
    expect(
        screen.getByText(
            /Existing invoice, bill, credit-note, acknowledgement and statement numbers never change/,
        ),
    ).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Prefix'), {
        target: { value: 'CR' },
    });
    fireEvent.click(
        screen.getByLabelText(
            'Include issue year and restart numbering annually',
        ),
    );
    expect(screen.getByText('CR-00008')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save credit notes' }));
    expect(calls.patch).toHaveBeenCalledWith(
        '/admin/document-numbering',
        {
            type: 'credit_note',
            prefix: 'CR',
            padding: 5,
            reset_annually: false,
            next_number: 8,
            year: 2026,
        },
        expect.anything(),
    );
    fireEvent.change(screen.getByLabelText('Issue year'), {
        target: { value: '2027' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'View year' }));
    expect(calls.get).toHaveBeenCalledWith('/admin/document-numbering', {
        year: '2027',
    });
});

it('saves payment acknowledgement numbering independently', () => {
    calls.patch.mockClear();
    render(
        <DocumentNumberingIndex
            year={2026}
            series={[
                {
                    type: 'payment_acknowledgement',
                    label: 'Payment acknowledgements',
                    prefix: 'PA',
                    padding: 5,
                    reset_annually: true,
                    next_number: 3,
                    year: 2026,
                },
            ]}
        />,
    );
    expect(screen.getByText('PA-2026-00003')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Next number'), {
        target: { value: '10' },
    });
    fireEvent.click(
        screen.getByRole('button', { name: 'Save payment acknowledgements' }),
    );
    expect(calls.patch).toHaveBeenCalledWith(
        '/admin/document-numbering',
        {
            type: 'payment_acknowledgement',
            prefix: 'PA',
            padding: 5,
            reset_annually: true,
            next_number: 10,
            year: 2026,
        },
        expect.anything(),
    );
});
