import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CalendarClock } from 'lucide-react';
import { useRef } from 'react';
import { InvoiceForm } from '@/components/admin/invoice-form';
import type { InvoiceFormHandle } from '@/components/admin/invoice-form';
import { DemoFillButton } from '@/components/dev/demo-fill-button';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    create as invoiceCreate,
    index as invoiceIndex,
} from '@/routes/admin/invoices';
import { create as recurringInvoiceCreate } from '@/routes/admin/recurring-invoices';
import type { InvoiceFormOptions, InvoiceType } from '@/types';

interface Props extends InvoiceFormOptions {
    type: InvoiceType;
}

export default function InvoiceCreate({
    type,
    canDemoFill = false,
    ...options
}: Props) {
    const isSales = type === 'sales';
    const title = isSales ? 'New invoice' : 'New bill';

    // The button sits in the header beside Back, but the state it fills lives
    // in the form. A handle is the smallest seam that keeps both where they
    // belong.
    const formRef = useRef<InvoiceFormHandle>(null);

    return (
        <>
            <Head title={title} />

            <PageContainer>
                <PageHeader
                    eyebrow="ACCOUNTING"
                    title={title}
                    description={
                        isSales
                            ? 'Numbered and saved as a draft first. It reaches the ledger only when you approve it.'
                            : 'Records what a supplier has billed the school. Approving it posts the payable and the input VAT.'
                    }
                    actions={
                        <div className="flex items-center gap-2">
                            {canDemoFill && (
                                <DemoFillButton
                                    onFill={() =>
                                        formRef.current?.fillWithDemoData()
                                    }
                                />
                            )}
                            <Button asChild variant="outline">
                                <Link
                                    href={invoiceIndex({ query: { type } }).url}
                                >
                                    <ArrowLeft className="mr-1 h-4 w-4" />
                                    Back to {isSales ? 'invoices' : 'bills'}
                                </Link>
                            </Button>
                        </div>
                    }
                />
                <div className="flex w-full max-w-5xl min-w-0 flex-col gap-6">
                    {isSales && (
                        <Alert>
                            <CalendarClock />
                            <AlertTitle>Billing on a schedule?</AlertTitle>
                            <AlertDescription className="flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <p>
                                    Start a recurring invoice for fees billed
                                    every month, quarter or another interval.
                                </p>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="shrink-0"
                                >
                                    <Link
                                        href={
                                            recurringInvoiceCreate({
                                                query: options.initialContactId
                                                    ? {
                                                          contact_id:
                                                              options.initialContactId,
                                                      }
                                                    : {},
                                            }).url
                                        }
                                    >
                                        <CalendarClock data-icon="inline-start" />
                                        New recurring invoice
                                    </Link>
                                </Button>
                            </AlertDescription>
                        </Alert>
                    )}
                    <InvoiceForm
                        ref={formRef}
                        mode={{ kind: 'create', type }}
                        {...options}
                    />
                </div>
            </PageContainer>
        </>
    );
}

InvoiceCreate.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Invoices', href: invoiceIndex().url },
        { title: 'New', href: invoiceCreate().url },
    ],
};
