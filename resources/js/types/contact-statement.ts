import type { CurrencyCode, CurrencyDisplay } from '@/types/currency';
import type { Paginator } from '@/types/pagination';

export type ContactStatementType = 'customer' | 'supplier';

export interface ContactStatementBalance {
    unpaid_centavos: number;
    unapplied_credit_centavos: number;
    advance_centavos: number;
    net_centavos: number;
}

export interface ContactStatementActivity {
    id: string;
    date: string;
    type: string;
    reference: string;
    description: string;
    increase_centavos: number;
    decrease_centavos: number;
    running_balance_centavos: number;
}

export interface ContactStatementInvoice {
    id: number;
    number: string;
    issue_date: string;
    due_date: string | null;
    original_centavos: number;
    paid_centavos: number;
    credited_centavos: number;
    due_centavos: number;
    is_opening_item: boolean;
}

export interface ContactStatementCredit {
    id: number;
    number: string;
    issue_date: string;
    total_centavos: number;
    applied_centavos: number;
    available_centavos: number;
}

export interface ContactStatementAdvance {
    payment_id: number;
    reference: string | null;
    payment_date: string;
    amount_centavos: number;
}

export interface ContactStatementPreview {
    type: ContactStatementType;
    currency: CurrencyCode;
    currency_display: CurrencyDisplay;
    contact: {
        id: number;
        name: string;
        code: string;
        email: string | null;
        address: string | null;
        tin: string | null;
    };
    period: { from: string; to: string };
    opening: ContactStatementBalance;
    closing: ContactStatementBalance;
    activity: ContactStatementActivity[];
    invoices: ContactStatementInvoice[];
    credits: ContactStatementCredit[];
    advances: ContactStatementAdvance[];
    blocking_errors: string[];
    warnings: string[];
    source_fingerprint: string;
}

export interface ContactStatementSummary {
    id: number;
    number: string;
    type: ContactStatementType;
    from: string;
    to: string;
    issued_at: string;
    issued_by: string | null;
    contact_name: string;
}

export interface ContactStatementFilters {
    contact_id: number | null;
    type: ContactStatementType;
    from: string;
    to: string;
}

export interface ContactStatementIndexProps {
    today?: string;
    filters: ContactStatementFilters;
    contactOptions: {
        id: number;
        name: string;
        tin: string | null;
        is_customer: boolean;
        is_supplier: boolean;
        is_active?: boolean;
    }[];
    preview: ContactStatementPreview | null;
    saved_statements: Paginator<ContactStatementSummary>;
    can: { save: boolean };
}

export interface ContactStatementDelivery {
    id: number;
    recipient: string;
    status: 'queued' | 'sending' | 'sent' | 'failed';
    queued_at: string;
    attempted_at: string | null;
    sent_at: string | null;
    failed_at: string | null;
    last_error: string | null;
}

export interface ContactStatementShowProps {
    statement: ContactStatementSummary & {
        currency: CurrencyCode;
        currency_display: CurrencyDisplay;
        recipient_email: string | null;
        deliveries: ContactStatementDelivery[];
        snapshot: ContactStatementPreview & {
            organisation?: Record<string, unknown>;
        };
    };
    can: { save: boolean; download: boolean; send: boolean };
}
