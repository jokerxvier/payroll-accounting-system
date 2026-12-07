import { Head } from '@inertiajs/react';
import { CreditNoteForm } from '@/components/admin/credit-note-form';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordCurrency } from '@/components/record-currency';
import { show as invoiceShow } from '@/routes/admin/invoices';
import type { CreditNoteFormProps } from '@/types/credit-note';

export default function CreditNoteCreate(props: CreditNoteFormProps) {
    return (
        <RecordCurrency
            currency={props.source_invoice.currency}
            display={props.source_invoice.currency_display}
        >
            <Head title="Add credit note" />
            <PageContainer>
                <PageHeader
                    title="Add credit note"
                    description="Reduce an original invoice charge, then review and issue the credit."
                    backHref={invoiceShow(props.source_invoice.id).url}
                />
                <div className="flex w-full max-w-3xl min-w-0 flex-col gap-6">
                    <CreditNoteForm {...props} />
                </div>
            </PageContainer>
        </RecordCurrency>
    );
}

CreditNoteCreate.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Credit notes', href: '/admin/credit-notes' },
        { title: 'New', href: '#' },
    ],
};
