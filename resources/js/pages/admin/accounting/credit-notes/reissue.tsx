import { Head } from '@inertiajs/react';
import { CreditNoteForm } from '@/components/admin/credit-note-form';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { show } from '@/routes/admin/credit-notes';
import type {
    CreditNoteDetail,
    CreditNoteFormProps,
} from '@/types/credit-note';

export default function CreditNoteReissue(
    props: CreditNoteFormProps & { credit_note: CreditNoteDetail },
) {
    return (
        <>
            <Head title={`Void & reissue ${props.credit_note.number}`} />
            <PageContainer>
                <PageHeader
                    title="Void & Reissue credit note"
                    description="Review the replacement first. The original credit stays unchanged until you save."
                    backHref={show(props.credit_note.id).url}
                />
                <div className="flex w-full max-w-3xl min-w-0 flex-col gap-6">
                    <CreditNoteForm {...props} reissuing />
                </div>
            </PageContainer>
        </>
    );
}

CreditNoteReissue.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Credit notes', href: '/admin/credit-notes' },
        { title: 'Void & Reissue', href: '#' },
    ],
};
