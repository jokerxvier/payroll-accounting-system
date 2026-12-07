import { Head } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import { useRef } from 'react';
import { InvoiceForm } from '@/components/admin/invoice-form';
import type { InvoiceFormHandle } from '@/components/admin/invoice-form';
import { DemoFillButton } from '@/components/dev/demo-fill-button';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import {
    create as recurringInvoiceCreate,
    index as recurringInvoiceIndex,
} from '@/routes/admin/recurring-invoices';
import type { InvoiceFormOptions } from '@/types';

export default function RecurringInvoiceCreate({
    canDemoFill = false,
    ...options
}: InvoiceFormOptions) {
    const formRef = useRef<InvoiceFormHandle>(null);

    return (
        <>
            <Head title="New recurring invoice" />
            <PageContainer>
                <PageHeader
                    title="New recurring invoice"
                    icon={CalendarClock}
                    backHref={recurringInvoiceIndex().url}
                    description="Create the first draft and set when future invoices should be generated. Every invoice needs approval before it reaches the ledger."
                    actions={
                        canDemoFill ? (
                            <DemoFillButton
                                onFill={() =>
                                    formRef.current?.fillWithDemoData()
                                }
                            />
                        ) : undefined
                    }
                />
                <div className="flex w-full max-w-5xl min-w-0 flex-col gap-6">
                    <InvoiceForm
                        ref={formRef}
                        mode={{
                            kind: 'create',
                            type: 'sales',
                            recurring: true,
                        }}
                        {...options}
                    />
                </div>
            </PageContainer>
        </>
    );
}

RecurringInvoiceCreate.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Recurring invoices', href: recurringInvoiceIndex().url },
        { title: 'New', href: recurringInvoiceCreate().url },
    ],
};
