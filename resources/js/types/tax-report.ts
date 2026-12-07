import type { Paginator } from '@/types/pagination';

export interface TaxReportFilters {
    from: string;
    to: string;
    per_page?: number;
}

export interface AccountingTaxRow {
    id: number;
    date: string;
    journal_entry_id: number;
    entry_number: string;
    reference: string | null;
    description: string | null;
    source_type:
        | 'sales_invoice'
        | 'purchase_bill'
        | 'credit_note'
        | 'adjustment';
    is_reversal: boolean;
    account_code: string;
    account_name: string;
    tax_type: 'output' | 'input';
    debit_centavos: number;
    credit_centavos: number;
    tax_centavos: number;
}

export interface AccountingTaxTotals {
    output_tax_centavos: number;
    input_tax_centavos: number;
    net_tax_centavos: number;
    entry_count: number;
}

export interface AccountingTaxReportProps {
    filters: TaxReportFilters;
    report: {
        currency: string;
        from: string;
        to: string;
        totals: AccountingTaxTotals;
        ytd_from: string;
        ytd_to: string;
        ytd_totals: AccountingTaxTotals;
        rows: Paginator<AccountingTaxRow>;
        notes: string[];
    };
}

export interface PayrollTaxTotals {
    payslip_count: number;
    gross_pay_centavos: number;
    taxable_income_centavos: number;
    employee_tax_centavos: number;
    employer_tax_centavos: number;
    total_tax_centavos: number;
}

export interface PayrollTaxRow {
    employee_profile_id: number;
    lms_staff_id: number;
    full_name: string;
    staff_no: string | null;
    period: PayrollTaxTotals;
    ytd: PayrollTaxTotals;
}

export interface PayrollTaxReportProps {
    filters: TaxReportFilters;
    report: {
        currency: string;
        ytd_from: string;
        ytd_to: string;
        employee_count: number;
        totals: PayrollTaxTotals;
        ytd_totals: PayrollTaxTotals;
    };
    rows: Paginator<PayrollTaxRow>;
}
