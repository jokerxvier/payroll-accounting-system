import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import ContactStatementsIndex from '@/pages/admin/accounting/reports/contact-statements/index';
import ContactStatementShow from '@/pages/admin/accounting/reports/contact-statements/show';
import type {
    ContactStatementIndexProps,
    ContactStatementPreview,
    ContactStatementSummary,
} from '@/types/contact-statement';

const calls = vi.hoisted(() => ({
    post: vi.fn(),
    get: vi.fn(),
    routerGet: vi.fn(),
    pageErrors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
            <a {...props}>{children}</a>
        ),
        router: { get: (...args: unknown[]) => calls.routerGet(...args) },
        usePage: () => ({ props: { errors: calls.pageErrors } }),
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
                get: (url: string, options: unknown) =>
                    calls.get(url, data, options),
                post: (url: string, options: unknown) => {
                    setProcessing(true);
                    calls.post(url, data, {
                        ...(options as object),
                        onError: (nextErrors: Record<string, string>) => {
                            setErrors(nextErrors);
                            setProcessing(false);
                        },
                    });
                },
            };
        },
    };
});

vi.mock('@/components/ui/date-picker', () => ({
    DatePicker: ({
        id,
        value,
        onChange,
    }: {
        id: string;
        value: string;
        onChange: (value: string) => void;
    }) => (
        <input
            id={id}
            value={value}
            onChange={(event) => onChange(event.target.value)}
        />
    ),
}));

function preview(
    overrides: Partial<ContactStatementPreview> = {},
): ContactStatementPreview {
    return {
        type: 'customer',
        currency: 'AED',
        currency_display: 'code',
        contact: {
            id: 7,
            name: 'Example Trading',
            code: 'EXAMPLE',
            email: null,
            address: null,
            tin: null,
        },
        period: { from: '2026-11-01', to: '2026-11-30' },
        opening: {
            unpaid_centavos: 10000,
            unapplied_credit_centavos: 0,
            advance_centavos: 0,
            net_centavos: 10000,
        },
        closing: {
            unpaid_centavos: 18000,
            unapplied_credit_centavos: 2000,
            advance_centavos: 1000,
            net_centavos: 15000,
        },
        activity: [
            {
                id: 'invoice:2',
                date: '2026-11-15',
                type: 'invoice',
                reference: 'INV-2',
                description: 'Invoice issued',
                increase_centavos: 5000,
                decrease_centavos: 0,
                running_balance_centavos: 15000,
            },
        ],
        invoices: [
            {
                id: 2,
                number: 'INV-2',
                issue_date: '2026-11-15',
                due_date: '2026-11-30',
                original_centavos: 22000,
                paid_centavos: 3000,
                credited_centavos: 1000,
                due_centavos: 18000,
                is_opening_item: false,
            },
        ],
        credits: [
            {
                id: 3,
                number: 'CN-3',
                issue_date: '2026-11-20',
                total_centavos: 3000,
                applied_centavos: 1000,
                available_centavos: 2000,
            },
        ],
        advances: [
            {
                payment_id: 4,
                reference: 'PAY-4',
                payment_date: '2026-11-22',
                amount_centavos: 1000,
            },
        ],
        warnings: [],
        blocking_errors: [],
        source_fingerprint: 'preview-1',
        ...overrides,
    };
}

function summary(): ContactStatementSummary {
    return {
        id: 9,
        number: 'SOA-2026-00009',
        type: 'customer',
        from: '2026-11-01',
        to: '2026-11-30',
        issued_at: '2026-11-30T09:00:00Z',
        issued_by: 'Accountant',
        contact_name: 'Example Trading',
    };
}

function props(
    overrides: Partial<ContactStatementIndexProps> = {},
): ContactStatementIndexProps {
    return {
        today: '2026-11-29',
        filters: {
            contact_id: 7,
            type: 'customer',
            from: '2026-11-01',
            to: '2026-11-30',
        },
        contactOptions: [
            {
                id: 7,
                name: 'Example Trading',
                tin: null,
                is_customer: true,
                is_supplier: true,
            },
        ],
        preview: preview(),
        saved_statements: {
            data: [],
            current_page: 1,
            last_page: 1,
            per_page: 25,
            total: 0,
            from: null,
            to: null,
            links: [],
        },
        can: { save: true },
        ...overrides,
    };
}

beforeEach(() => {
    vi.clearAllMocks();
    calls.pageErrors = {};
});

it('saves the displayed business dates and fingerprint with one key across retries', () => {
    render(<ContactStatementsIndex {...props()} />);
    fireEvent.click(screen.getByRole('button', { name: 'Save statement' }));

    const [url, payload, callbacks] = calls.post.mock.calls[0];
    expect(url).toBe('/admin/reports/contact-statements');
    expect(payload).toEqual({
        contact_id: 7,
        type: 'customer',
        from: '2026-11-01',
        to: '2026-11-30',
        preview_fingerprint: 'preview-1',
        creation_key: expect.stringMatching(/^[0-9a-f-]{36}$/),
    });

    act(() =>
        callbacks.onError({
            preview_fingerprint: 'Transactions changed. Refresh the preview.',
        }),
    );
    expect(
        screen.getByText('Transactions changed. Refresh the preview.'),
    ).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save statement' }));
    expect(calls.post.mock.calls[1][1].creation_key).toBe(payload.creation_key);
});

it('uses a fresh key when a new preview replaces the previous result', () => {
    const { rerender } = render(<ContactStatementsIndex {...props()} />);
    fireEvent.click(screen.getByRole('button', { name: 'Save statement' }));
    const firstKey = calls.post.mock.calls[0][1].creation_key;

    rerender(
        <ContactStatementsIndex
            {...props({
                preview: preview({ source_fingerprint: 'preview-2' }),
            })}
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Save statement' }));
    expect(calls.post.mock.calls[1][1].creation_key).not.toBe(firstKey);
    expect(calls.post.mock.calls[1][1].preview_fingerprint).toBe('preview-2');
});

it('requires a fresh preview after changing dates and submits the chosen filters', () => {
    render(<ContactStatementsIndex {...props()} />);
    fireEvent.change(screen.getByLabelText('From'), {
        target: { value: '2026-10-01' },
    });
    expect(
        screen.getByRole('button', { name: 'Save statement' }),
    ).toBeDisabled();
    expect(screen.getByText('Filters have changed')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Update preview' }));
    expect(calls.get.mock.calls[0][1]).toEqual({
        contact_id: '7',
        type: 'customer',
        from: '2026-10-01',
        to: '2026-11-30',
    });
    expect(calls.get.mock.calls[0][2].preserveState).toBe('errors');
    expect(calls.post).not.toHaveBeenCalled();
});

it('keeps a redirected save error visible when changed transactions replace the preview', () => {
    const { rerender } = render(<ContactStatementsIndex {...props()} />);
    fireEvent.click(screen.getByRole('button', { name: 'Save statement' }));

    calls.pageErrors = {
        statement:
            'The statement changed since your preview. Preview it again before saving.',
    };
    rerender(
        <ContactStatementsIndex
            {...props({
                preview: preview({
                    source_fingerprint: 'preview-after-change',
                }),
            })}
        />,
    );

    expect(
        screen.getByText(
            'The statement changed since your preview. Preview it again before saving.',
        ),
    ).toBeInTheDocument();
});

it('blocks saving incomplete history while keeping the preview and warnings visible', () => {
    render(
        <ContactStatementsIndex
            {...props({
                preview: preview({
                    blocking_errors: [
                        'An opening item needs a dated payment history.',
                    ],
                    warnings: ['A backdated entry was included.'],
                }),
            })}
        />,
    );
    expect(
        screen.getByText('An opening item needs a dated payment history.'),
    ).toBeInTheDocument();
    expect(
        screen.getByText('A backdated entry was included.'),
    ).toBeInTheDocument();
    expect(
        screen.getByRole('button', { name: 'Save statement' }),
    ).toBeDisabled();
    expect(screen.getByText('Running net position')).toBeInTheDocument();
});

it('allows auditors to preview and download saved copies without a save action', () => {
    const initial = props();
    render(
        <ContactStatementsIndex
            {...initial}
            can={{ save: false }}
            saved_statements={{
                ...initial.saved_statements,
                data: [summary()],
                total: 1,
                from: 1,
                to: 1,
            }}
        />,
    );
    expect(
        screen.queryByRole('button', { name: 'Save statement' }),
    ).not.toBeInTheDocument();
    expect(
        screen.getByRole('button', { name: 'Update preview' }),
    ).toBeEnabled();
    expect(
        screen.getByRole('link', { name: 'Download SOA-2026-00009 PDF' }),
    ).toHaveAttribute('href', '/admin/reports/contact-statements/9/pdf');
    expect(
        screen.getByRole('link', { name: 'Download SOA-2026-00009 Excel' }),
    ).toHaveAttribute('href', '/admin/reports/contact-statements/9/xlsx');
});

it('pages saved copies using the applied account filters instead of unsent edits', () => {
    const initial = props();
    render(
        <ContactStatementsIndex
            {...initial}
            saved_statements={{
                ...initial.saved_statements,
                data: [summary()],
                last_page: 2,
                total: 21,
                from: 1,
                to: 20,
            }}
        />,
    );
    fireEvent.change(screen.getByLabelText('From'), {
        target: { value: '2026-10-01' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));

    expect(calls.routerGet).toHaveBeenCalledWith(
        '/admin/reports/contact-statements',
        {
            contact_id: 7,
            type: 'customer',
            from: '2026-11-01',
            to: '2026-11-30',
            page: 2,
        },
        { preserveScroll: true },
    );
});

it('keeps customer credits, advances, cash paid and unpaid amounts distinct', () => {
    render(<ContactStatementsIndex {...props()} />);
    expect(screen.getByText('Cash paid')).toBeInTheDocument();
    expect(screen.getByText('Credit applied')).toBeInTheDocument();
    expect(screen.getByText('Unallocated advance')).toBeInTheDocument();
    expect(screen.getByText(/Amounts in AED/)).toBeInTheDocument();
    expect(screen.getAllByText('AED 150.00').length).toBeGreaterThan(0);
});

it('labels each opening and closing comparison while retaining full large amounts', () => {
    const report = preview();
    render(
        <ContactStatementsIndex
            {...props({
                preview: preview({
                    opening: {
                        ...report.opening,
                        unapplied_credit_centavos: 123456789012,
                    },
                    closing: {
                        ...report.closing,
                        unapplied_credit_centavos: 987654321000,
                    },
                }),
            })}
        />,
    );

    const creditComparison = screen.getByText(
        'Unused customer credit',
    ).parentElement!;
    const amounts = within(creditComparison).getAllByRole('definition');
    expect(amounts[0]).toHaveTextContent('Opening');
    expect(amounts[0]).toHaveTextContent('AED 1,234,567,890.12');
    expect(amounts[1]).toHaveTextContent('Closing');
    expect(amounts[1]).toHaveTextContent('AED 9,876,543,210.00');
});

it('identifies an advance even when its payment has no entered reference', () => {
    render(
        <ContactStatementsIndex
            {...props({
                preview: preview({
                    advances: [
                        {
                            payment_id: 4,
                            reference: null,
                            payment_date: '2026-11-22',
                            amount_centavos: 1000,
                        },
                    ],
                }),
            })}
        />,
    );

    expect(screen.getByText('PAY-4')).toBeInTheDocument();
});

it('shows supplier bills without presenting customer credits', () => {
    render(
        <ContactStatementsIndex
            {...props({
                filters: {
                    contact_id: 7,
                    type: 'supplier',
                    from: '2026-11-01',
                    to: '2026-11-30',
                },
                preview: preview({ type: 'supplier', credits: [] }),
            })}
        />,
    );
    expect(
        screen.getByText('Bill balances at 30 Nov 2026'),
    ).toBeInTheDocument();
    expect(
        screen.queryByText(/Customer credit balances at/),
    ).not.toBeInTheDocument();
    expect(
        screen.getByText('Supplier advances at 30 Nov 2026'),
    ).toBeInTheDocument();
});

it('renders the saved snapshot with its currency and regenerates the same account and range', () => {
    render(
        <ContactStatementShow
            statement={{
                ...summary(),
                currency: 'AED',
                currency_display: 'hidden',
                recipient_email: null,
                deliveries: [],
                snapshot: preview({ currency_display: 'hidden' }),
            }}
            can={{ save: false, download: true, send: false }}
        />,
    );
    expect(screen.getByRole('link', { name: 'Download PDF' })).toHaveAttribute(
        'href',
        '/admin/reports/contact-statements/9/pdf',
    );
    expect(
        screen.getByRole('link', { name: 'Download Excel' }),
    ).toHaveAttribute('href', '/admin/reports/contact-statements/9/xlsx');
    expect(screen.getByText(/Amounts in AED/)).toBeInTheDocument();
    expect(screen.getAllByText('150.00').length).toBeGreaterThan(0);
    expect(screen.queryByText('AED 150.00')).not.toBeInTheDocument();
    const regenerate = screen.getByRole('link', { name: 'Regenerate preview' });
    expect(regenerate).toHaveAttribute(
        'href',
        '/admin/reports/contact-statements?contact_id=7&type=customer&from=2026-11-01&to=2026-11-30',
    );
});

it('leads with the applied contact and links back to its overview', () => {
    render(<ContactStatementsIndex {...props()} />);

    expect(
        screen.getByRole('heading', { level: 1, name: 'Example Trading' }),
    ).toBeInTheDocument();
    expect(
        screen.getByRole('link', { name: 'Back to contact' }),
    ).toHaveAttribute('href', '/admin/contacts/7');
    const saveButton = screen.getByRole('button', { name: 'Save statement' });
    const balances = screen.getByRole('heading', {
        name: 'Unpaid invoices at 30 Nov 2026',
    });
    expect(
        saveButton.compareDocumentPosition(balances) &
            Node.DOCUMENT_POSITION_FOLLOWING,
    ).toBeTruthy();
});

it.each([
    ['This month', '2026-11-01', '2026-11-29'],
    ['Last month', '2026-10-01', '2026-10-31'],
    ['This year', '2026-01-01', '2026-11-29'],
])(
    'sets the %s period from the reporting date without saving',
    (label, from, to) => {
        render(<ContactStatementsIndex {...props()} />);

        fireEvent.click(screen.getByRole('button', { name: label }));
        expect(screen.getByLabelText('From')).toHaveValue(from);
        expect(screen.getByLabelText('Through')).toHaveValue(to);
        expect(
            screen.getByRole('button', { name: 'Save statement' }),
        ).toBeDisabled();
        expect(calls.post).not.toHaveBeenCalled();
        expect(calls.get).not.toHaveBeenCalled();
    },
);

it('searches contacts and requires a new preview when a different account is selected', () => {
    const initial = props();
    render(
        <ContactStatementsIndex
            {...initial}
            contactOptions={[
                ...initial.contactOptions,
                {
                    id: 8,
                    name: 'Marina Family',
                    tin: null,
                    is_customer: true,
                    is_supplier: false,
                },
            ]}
        />,
    );

    fireEvent.click(screen.getByRole('combobox', { name: 'Customer' }));
    fireEvent.change(screen.getByPlaceholderText(/Search by name or TIN/), {
        target: { value: 'Marina' },
    });
    fireEvent.click(screen.getByRole('option', { name: /Marina Family/ }));
    expect(
        screen.getByRole('combobox', { name: 'Customer' }),
    ).toHaveTextContent('Marina Family');
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent(
        'Example Trading',
    );
    expect(
        screen.getByRole('button', { name: 'Save statement' }),
    ).toBeDisabled();
    fireEvent.click(screen.getByRole('button', { name: 'Update preview' }));
    expect(calls.get.mock.calls[0][1].contact_id).toBe('8');
});

it('switches report sections without losing the balance summary or review notes', () => {
    render(
        <ContactStatementsIndex
            {...props({
                preview: preview({
                    warnings: ['Check the opening allocation.'],
                }),
            })}
        />,
    );

    const invoices = screen.getByRole('tab', { name: /Invoice balances/ });
    fireEvent.mouseDown(invoices, { button: 0, ctrlKey: false });
    expect(invoices).toHaveAttribute('aria-selected', 'true');
    expect(screen.getByRole('tab', { name: /Activity/ })).toHaveAttribute(
        'aria-selected',
        'false',
    );
    expect(
        screen.getByRole('heading', { name: 'Unpaid invoices at 30 Nov 2026' }),
    ).toBeInTheDocument();
    expect(
        screen.getByText('Check the opening allocation.'),
    ).toBeInTheDocument();
});

it('preserves the sign of a customer credit net position', () => {
    const report = preview();
    render(
        <ContactStatementsIndex
            {...props({
                preview: preview({
                    closing: {
                        ...report.closing,
                        unpaid_centavos: 0,
                        net_centavos: -3000,
                    },
                    activity: [
                        {
                            ...report.activity[0],
                            running_balance_centavos: -3000,
                        },
                    ],
                }),
            })}
        />,
    );

    expect(screen.getAllByText('−AED 30.00')).toHaveLength(2);
});

it('does not offer customer credit columns on supplier bill balances', () => {
    render(
        <ContactStatementsIndex
            {...props({ preview: preview({ type: 'supplier', credits: [] }) })}
        />,
    );

    expect(screen.queryByText('Credit applied')).not.toBeInTheDocument();
    expect(
        screen.queryByText('Unused customer credit'),
    ).not.toBeInTheDocument();
});

it('keeps the general statement screen usable before selecting a contact', () => {
    const initial = props();
    render(
        <ContactStatementsIndex
            {...initial}
            filters={{ ...initial.filters, contact_id: null }}
            preview={null}
        />,
    );

    expect(
        screen.getByRole('heading', { level: 1, name: 'Statements' }),
    ).toBeInTheDocument();
    expect(
        screen.getByRole('button', { name: 'Preview statement' }),
    ).toBeDisabled();
    expect(screen.getByRole('link', { name: 'Contacts' })).toHaveAttribute(
        'href',
        '/admin/contacts',
    );
    expect(
        screen.queryByRole('button', { name: 'Save statement' }),
    ).not.toBeInTheDocument();
});

it('links a saved statement back to the correct contact and honours download permissions', () => {
    render(
        <ContactStatementShow
            statement={{
                ...summary(),
                currency: 'AED',
                currency_display: 'code',
                recipient_email: null,
                deliveries: [],
                snapshot: preview(),
            }}
            can={{ save: false, download: false, send: false }}
        />,
    );

    expect(
        screen.getByRole('link', { name: 'Back to contact' }),
    ).toHaveAttribute('href', '/admin/contacts/7');
    expect(
        screen.queryByRole('link', { name: 'Download PDF' }),
    ).not.toBeInTheDocument();
    expect(
        screen.queryByRole('link', { name: 'Download Excel' }),
    ).not.toBeInTheDocument();
});
