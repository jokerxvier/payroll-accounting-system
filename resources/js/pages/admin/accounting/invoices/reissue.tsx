import { Head, Link } from '@inertiajs/react';
import { Files } from 'lucide-react';
import { InvoiceForm } from '@/components/admin/invoice-form';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    index as invoiceIndex,
    show as invoiceShow,
} from '@/routes/admin/invoices';
import type { InvoiceReissueProps } from '@/types';

export default function InvoiceReissue({
    invoice,
    defaultReversalDate,
    ...options
}: InvoiceReissueProps) {
    const original = invoice.number ?? `Invoice #${invoice.id}`;

    return (
        <>
            <Head title={`Void & reissue ${original}`} />
            <PageContainer>
                <PageHeader
                    title="Void & Reissue"
                    backHref={invoiceShow({ invoice: invoice.id }).url}
                    description="Review the replacement before saving. The original invoice remains unchanged until you submit this form."
                />
                <div className="flex w-full max-w-5xl min-w-0 flex-col gap-6">
                    <Alert>
                        <Files aria-hidden="true" />
                        <AlertTitle>Replacing {original}</AlertTitle>
                        <AlertDescription>
                            <p>
                                Saving voids{' '}
                                <Link
                                    href={
                                        invoiceShow({ invoice: invoice.id }).url
                                    }
                                    className="underline underline-offset-4"
                                >
                                    {original}
                                </Link>{' '}
                                and creates a linked draft with a new invoice
                                number. The replacement must be approved before
                                it can be sent.
                            </p>
                            <p>
                                Payments and sent emails are not copied. Any
                                recurring schedule continues unchanged.
                            </p>
                        </AlertDescription>
                    </Alert>
                    <InvoiceForm
                        mode={{
                            kind: 'reissue',
                            invoice,
                            defaultReversalDate,
                        }}
                        {...options}
                    />
                </div>
            </PageContainer>
        </>
    );
}

InvoiceReissue.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Invoices', href: invoiceIndex().url },
        { title: 'Void & Reissue', href: '#' },
    ],
};
