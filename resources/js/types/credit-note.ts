import type { CurrencyCode, CurrencyDisplay } from '@/types/currency';
import type { Paginator } from '@/types/pagination';

export type CreditNoteStatus = 'draft' | 'approved' | 'voided';

export interface CreditSourceLine {
    id: number;
    description: string;
    remaining_net_centavos: number;
    remaining_tax_centavos: number;
}

export interface CreditSourceInvoice {
    id: number;
    number: string | null;
    contact_name: string | null;
    issue_date: string;
    currency: CurrencyCode;
    currency_display?: CurrencyDisplay;
    max_credit_centavos: number;
    lines: CreditSourceLine[];
}

export interface CreditNotePermissions {
    update: boolean;
    approve: boolean;
    allocate: boolean;
    void: boolean;
    download: boolean;
    send: boolean;
    reverse_allocation?: boolean;
    reissue?: boolean;
}

export interface CreditNoteRow {
    id: number;
    number: string | null;
    status: CreditNoteStatus;
    revision: number;
    issue_date: string;
    reason: string;
    contact_name: string | null;
    currency: CurrencyCode;
    currency_display?: CurrencyDisplay;
    source_invoice: { id: number; number: string | null };
    total_centavos: number;
    allocated_centavos: number;
    available_centavos: number;
    can: CreditNotePermissions;
}

export interface CreditNoteDetail extends CreditNoteRow {
    net_centavos: number;
    tax_centavos: number;
    source_invoice_line_ids: number[];
    approved_at: string | null;
    voided_at: string | null;
    void_date: string | null;
    void_reason: string | null;
    reissue_reason?: string | null;
    reissue_source?: { id: number; number: string | null } | null;
    reissue_replacement?: { id: number; number: string | null } | null;
    contact_email: string | null;
    sent_at: string | null;
    sent_to: string | null;
    latest_delivery?: {
        status: 'queued' | 'sending' | 'sent' | 'failed';
        recipient: string;
        queued_at: string | null;
        sent_at: string | null;
        failed_at: string | null;
        last_error: string | null;
    } | null;
    lines: {
        id: number;
        source_invoice_line_id: number;
        description: string;
        net_centavos: number;
        tax_centavos: number;
        total_centavos: number;
    }[];
    allocations: {
        id: number;
        invoice_id: number;
        invoice_number: string | null;
        amount_centavos: number;
        allocation_date: string;
        reversal_date: string | null;
    }[];
}

export interface CreditTargetInvoice {
    id: number;
    number: string | null;
    issue_date: string;
    balance_due_centavos: number;
}

export interface CreditNoteIndexProps {
    credit_notes: Paginator<CreditNoteRow>;
    filters: { search?: string; status?: string };
    can: { create: boolean };
}

export interface CreditNoteFormProps {
    source_invoice: CreditSourceInvoice;
    credit_note?: CreditNoteDetail;
    today: string;
    reissuing?: boolean;
}

export interface CreditNoteShowProps {
    credit_note: CreditNoteDetail;
    eligible_invoices: CreditTargetInvoice[];
    today: string;
}

export interface CreditNoteReportFigures {
    net_centavos: number;
    tax_centavos: number;
    total_centavos: number;
    applied_centavos: number;
    unapplied_centavos: number;
}

export interface CreditNoteReportRow extends CreditNoteReportFigures {
    id: number;
    number: string;
    issue_date: string;
    customer: string;
    invoice_id: number;
    invoice_number: string | null;
    reason: string;
    status: CreditNoteStatus;
}

export interface CreditNoteReportTotal extends CreditNoteReportFigures {
    status: CreditNoteStatus;
    count: number;
}

export interface CreditNoteReportFilters {
    from: string | null;
    to: string | null;
    contact_id: number | null;
    status: CreditNoteStatus | null;
}

export interface CreditNoteReportProps {
    rows: Paginator<CreditNoteReportRow>;
    totals: CreditNoteReportTotal[];
    filters: CreditNoteReportFilters;
    currency: CurrencyCode;
    pdfRowLimit: number;
    customers: { id: number; name: string }[];
}
