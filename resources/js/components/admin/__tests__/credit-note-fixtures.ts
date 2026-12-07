import type {
    CreditNoteDetail,
    CreditSourceInvoice,
} from '@/types/credit-note';

export const sourceInvoice: CreditSourceInvoice = {
    id: 7,
    number: 'INV-2026-00007',
    contact_name: 'Sample payer',
    issue_date: '2026-11-01',
    currency: 'AED',
    currency_display: 'code',
    max_credit_centavos: 15000,
    lines: [
        {
            id: 11,
            description: 'Tuition',
            remaining_net_centavos: 10000,
            remaining_tax_centavos: 2000,
        },
        {
            id: 12,
            description: 'Activity',
            remaining_net_centavos: 3000,
            remaining_tax_centavos: 0,
        },
    ],
};

export function creditNote(
    overrides: Partial<CreditNoteDetail> = {},
): CreditNoteDetail {
    return {
        id: 8,
        number: 'CN-2026-00008',
        status: 'draft',
        revision: 4,
        issue_date: '2026-11-26',
        reason: 'Cancelled activity',
        contact_name: 'Sample payer',
        currency: 'AED',
        currency_display: 'code',
        source_invoice: { id: 7, number: 'INV-2026-00007' },
        net_centavos: 2000,
        tax_centavos: 100,
        total_centavos: 2100,
        allocated_centavos: 0,
        available_centavos: 2100,
        source_invoice_line_ids: [],
        approved_at: null,
        voided_at: null,
        void_date: null,
        void_reason: null,
        contact_email: 'payer@example.com',
        sent_at: null,
        sent_to: null,
        lines: [
            {
                id: 1,
                source_invoice_line_id: 11,
                description: 'Tuition',
                net_centavos: 2000,
                tax_centavos: 100,
                total_centavos: 2100,
            },
        ],
        allocations: [],
        can: {
            update: true,
            approve: true,
            allocate: false,
            void: false,
            download: false,
            send: false,
        },
        ...overrides,
    };
}
