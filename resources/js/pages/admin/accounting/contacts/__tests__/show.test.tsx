import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ContactShow from '@/pages/admin/accounting/contacts/show';
import type { ContactActivityRow, ContactShowProps } from '@/types/contact';
import type { Paginator } from '@/types/pagination';

const calls = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: React.ComponentProps<'a'>) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { get: (...args: unknown[]) => calls.get(...args) },
    usePage: () => ({ props: { auth: { user: null }, errors: {} } }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        errors: {},
        processing: false,
        isDirty: false,
        setData: vi.fn(),
        setDefaults: vi.fn(),
        clearErrors: vi.fn(),
        reset: vi.fn(),
        patch: vi.fn(),
        post: (...args: unknown[]) => calls.post(...args),
    }),
}));

function paginator<T>(data: T[]): Paginator<T> {
    return {
        data,
        current_page: 1,
        last_page: 1,
        per_page: 25,
        total: data.length,
        from: data.length ? 1 : null,
        to: data.length || null,
        links: [],
    };
}

const activity: ContactActivityRow = {
    id: 12,
    kind: 'invoice',
    number: 'INV-2026-00012',
    reference: 'Tuition',
    date: '2026-11-01',
    due_date: '2026-11-20',
    currency: 'PHP',
    total_centavos: 100000,
    paid_centavos: 30000,
    credited_centavos: 20000,
    due_centavos: 50000,
    status: 'partially_paid',
    sent_at: null,
    sent_to: null,
    can_send: true,
    url: '/admin/invoices/12',
    payment_type: null,
};

function props(): ContactShowProps {
    return {
        contact: {
            id: 5,
            code: 'FAMILY-5',
            name: 'Santos Family',
            is_customer: true,
            is_supplier: false,
            tin: null,
            email: 'santos@example.test',
            phone: '012345',
            address: 'Manila',
            receivable_account_id: null,
            payable_account_id: null,
            receivable_account: null,
            payable_account: null,
            lms_student_id: null,
            is_active: true,
            notes: 'Tuition payer',
            can: { update: true, delete: false },
        },
        currency: 'PHP',
        currency_display: 'code',
        filters: {
            tab: 'activity',
            category: 'invoices',
            search: '',
            status: '',
            email: 'all',
            sort: 'date',
            direction: 'desc',
        },
        summary: {
            customer: {
                has_history: true,
                outstanding_centavos: 50000,
                overdue_centavos: 50000,
                advance_centavos: 10000,
                available_credit_centavos: 25000,
            },
            supplier: {
                has_history: false,
                outstanding_centavos: 0,
                overdue_centavos: 0,
                advance_centavos: 0,
                available_credit_centavos: 0,
            },
            pending_send_count: 1,
        },
        cashflow: [
            {
                month: '2026-11',
                label: 'Nov 2026',
                receipts_centavos: 40000,
                payments_centavos: 0,
            },
        ],
        activity: paginator([activity]),
        documents: null,
        students: [],
        accounts: {
            receivable: { id: 1, code: '1200', name: 'Receivables' },
            payable: { id: 2, code: '2100', name: 'Payables' },
        },
        receivableAccountOptions: [],
        payableAccountOptions: [],
        back_url: '/admin/contacts?search=Santos&page=2',
        branding: { logo_missing: false, can_manage: false },
        warnings: [],
        can: {
            update: true,
            create_invoice: true,
            create_bill: false,
            receive_payment: true,
            make_payment: false,
            customer_statement: true,
            supplier_statement: false,
        },
    };
}

beforeEach(() => vi.clearAllMocks());

describe('ContactShow', () => {
    it('shows balances separately from cash and links to the original invoice', () => {
        render(<ContactShow {...props()} />);
        expect(
            screen.getByRole('heading', { name: 'Santos Family' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Owed to you')).toBeInTheDocument();
        expect(screen.getByText('Available credit')).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'INV-2026-00012' }),
        ).toHaveAttribute('href', '/admin/invoices/12');
        const row = screen.getByRole('row', { name: /INV-2026-00012/ });
        expect(within(row).getByText(/300\.00/)).toBeInTheDocument();
        expect(within(row).getByText(/200\.00/)).toBeInTheDocument();
        expect(within(row).getByText(/500\.00/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Back' })).toHaveAttribute(
            'href',
            '/admin/contacts?search=Santos&page=2',
        );
    });

    it('offers a table alternative with exact monthly totals', () => {
        render(<ContactShow {...props()} />);
        fireEvent.click(screen.getByRole('radio', { name: 'Table' }));
        expect(screen.getByText('Nov 2026')).toBeInTheDocument();
        expect(screen.getByText(/400\.00/)).toBeInTheDocument();
    });

    it('filters pending invoices and retains the return destination', () => {
        render(<ContactShow {...props()} />);
        fireEvent.click(
            screen.getByRole('button', { name: /Invoices to email/ }),
        );
        expect(calls.get).toHaveBeenCalledWith(
            '/admin/contacts/5',
            expect.objectContaining({
                tab: 'activity',
                category: 'invoices',
                email: 'pending',
                return_to: '/admin/contacts?search=Santos&page=2',
            }),
            expect.any(Object),
        );
    });

    it('opens recipient review without sending automatically', () => {
        render(<ContactShow {...props()} />);
        fireEvent.click(
            screen.getByRole('button', { name: 'Send invoice INV-2026-00012' }),
        );
        expect(
            screen.getByRole('dialog', { name: 'Send INV-2026-00012' }),
        ).toBeInTheDocument();
        expect(screen.getByRole('textbox', { name: 'Send to' })).toHaveValue(
            'santos@example.test',
        );
        expect(calls.post).not.toHaveBeenCalled();
    });

    it('keeps historical supplier balances visible after the role is removed', () => {
        const data = props();
        data.summary.supplier = {
            ...data.summary.supplier,
            has_history: true,
            outstanding_centavos: 15000,
        };
        render(<ContactShow {...data} />);
        expect(screen.getByText('You owe')).toBeInTheDocument();
        expect(screen.getByText(/150\.00/)).toBeInTheDocument();
    });

    it('keeps inactive contacts readable and respects read-only permissions', () => {
        const data = props();
        data.contact.is_active = false;
        data.can = {
            ...data.can,
            update: false,
            create_invoice: false,
            receive_payment: false,
        };
        data.activity = paginator([{ ...activity, can_send: false }]);
        render(<ContactShow {...data} />);
        expect(screen.getByText('Inactive contact')).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Edit' }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'New' }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Send invoice/ }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'View statement' }),
        ).toHaveAttribute(
            'href',
            '/admin/reports/contact-statements?contact_id=5&type=customer',
        );
    });

    it('shows student snapshots and notes on the contact details tab', () => {
        const data = props();
        data.filters.tab = 'details';
        data.activity = null;
        data.students = [
            {
                id: 1,
                student_name: 'Ana Santos',
                relationship: 'Parent',
                is_primary_payer: true,
            },
        ];
        render(<ContactShow {...data} />);
        expect(screen.getByText('Ana Santos')).toBeInTheDocument();
        expect(screen.getByText('Primary payer')).toBeInTheDocument();
        expect(screen.getByText('Tuition payer')).toBeInTheDocument();
    });

    it('links to saved document files without issuing new copies', () => {
        const data = props();
        data.filters.tab = 'documents';
        data.activity = null;
        data.documents = paginator([
            {
                id: 'statement:2',
                kind: 'statement',
                number: 'SOA-2026-00002',
                date: '2026-11-29',
                status: 'saved',
                url: '/admin/reports/contact-statements/2',
                pdf_url: '/admin/reports/contact-statements/2/pdf',
                xlsx_url: '/admin/reports/contact-statements/2/xlsx',
            },
        ]);
        render(<ContactShow {...data} />);
        expect(
            screen.getByRole('link', { name: 'Download SOA-2026-00002 PDF' }),
        ).toHaveAttribute('href', '/admin/reports/contact-statements/2/pdf');
        expect(
            screen.getByRole('link', { name: 'Download SOA-2026-00002 Excel' }),
        ).toBeInTheDocument();
        expect(calls.post).not.toHaveBeenCalled();
    });

    it('shows branding guidance only to users who can manage it', () => {
        const data = props();
        data.branding = { logo_missing: true, can_manage: true };
        render(<ContactShow {...data} />);
        expect(
            screen.getByRole('link', { name: 'Organization settings' }),
        ).toHaveAttribute('href', '/admin/organization');
    });

    it('does not claim delivery from a send timestamp', () => {
        const data = props();
        data.activity = paginator([
            {
                ...activity,
                sent_at: '2026-11-20T12:00:00Z',
                sent_to: 'santos@example.test',
            },
        ]);
        render(<ContactShow {...data} />);
        expect(screen.getByText('Send requested')).toBeInTheDocument();
        expect(screen.queryByText('Delivered')).not.toBeInTheDocument();
    });

    it('identifies pending invoices that need a recipient address', () => {
        const data = props();
        data.contact.email = null;
        render(<ContactShow {...data} />);
        expect(screen.getByText('Email required')).toBeInTheDocument();
        fireEvent.click(
            screen.getByRole('button', { name: 'Send invoice INV-2026-00012' }),
        );
        expect(
            screen.getByRole('button', { name: 'Send invoice' }),
        ).toBeDisabled();
    });
});
