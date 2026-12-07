export interface DocumentNumberSeries {
    type:
        | 'sales'
        | 'purchase'
        | 'credit_note'
        | 'payment_acknowledgement'
        | 'contact_statement';
    label: string;
    prefix: string;
    padding: number;
    reset_annually: boolean;
    next_number: number;
    year: number;
}

export interface DocumentNumberingProps {
    series: DocumentNumberSeries[];
    year: number;
}
