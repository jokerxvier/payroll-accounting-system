import { Head } from '@inertiajs/react';
import { CreditNoteForm } from '@/components/admin/credit-note-form';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordCurrency } from '@/components/record-currency';
import { show } from '@/routes/admin/credit-notes';
import type {
    CreditNoteDetail,
    CreditNoteFormProps,
} from '@/types/credit-note';

export default function CreditNoteEdit(
    props: CreditNoteFormProps & { credit_note: CreditNoteDetail },
) {
    return (
        <RecordCurrency
            currency={props.source_invoice.currency}
            display={props.source_invoice.currency_display}
        >
            <Head title="Edit credit note" />
            <PageContainer>
                <PageHeader
                    title={`Edit ${props.credit_note.number ?? 'draft credit note'}`}
                    description="Only drafts can be changed. Issued credits retain their saved figures."
                    backHref={show(props.credit_note.id).url}
                />
                <div className="flex w-full max-w-3xl min-w-0 flex-col gap-6">
                    <CreditNoteForm {...props} />
                </div>
            </PageContainer>
        </RecordCurrency>
    );
}

CreditNoteEdit.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Credit notes', href: '/admin/credit-notes' },
        { title: 'Edit draft', href: '#' },
    ],
};
