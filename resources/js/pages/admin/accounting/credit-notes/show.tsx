import { Head, Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import { CreditAllocationReversal } from '@/components/admin/credit-allocation-reversal';
import { CreditNoteActions } from '@/components/admin/credit-note-actions';
import { creditNoteActivityDate } from '@/components/admin/credit-note-dates';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordCurrency } from '@/components/record-currency';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { edit, index, pdf, reissue, show } from '@/routes/admin/credit-notes';
import { show as invoiceShow } from '@/routes/admin/invoices';
import type { CreditNoteShowProps } from '@/types/credit-note';

export default function CreditNoteShow(props: CreditNoteShowProps) {
    const credit = props.credit_note;
    const delivery = credit.latest_delivery;
    const emailPending =
        delivery?.status === 'queued' || delivery?.status === 'sending';

    useEffect(() => {
        if (!emailPending) {
            return;
        }

        const timer = window.setInterval(
            () => router.reload({ only: ['credit_note'] }),
            5000,
        );

        return () => window.clearInterval(timer);
    }, [emailPending]);

    return (
        <RecordCurrency
            currency={credit.currency}
            display={credit.currency_display}
        >
            <Head title={credit.number ?? 'Credit note'} />
            <PageContainer>
                <PageHeader
                    title={credit.number ?? `Credit note #${credit.id}`}
                    description={`${credit.contact_name ?? 'Customer'} · Amounts in ${credit.currency}`}
                    backHref={index().url}
                    actions={
                        <>
                            <Badge
                                variant={
                                    credit.status === 'voided'
                                        ? 'destructive'
                                        : 'secondary'
                                }
                            >
                                {credit.status === 'approved'
                                    ? 'Issued'
                                    : credit.status === 'draft'
                                      ? 'Draft'
                                      : 'Voided'}
                            </Badge>
                            {credit.can.update && credit.status === 'draft' && (
                                <Button asChild variant="outline">
                                    <Link href={edit(credit.id).url}>
                                        Edit draft
                                    </Link>
                                </Button>
                            )}
                            {credit.can.download && (
                                <Button asChild variant="outline">
                                    <a href={pdf(credit.id).url}>
                                        Download PDF
                                    </a>
                                </Button>
                            )}
                            {credit.can.reissue && (
                                <Button asChild variant="outline">
                                    <Link href={reissue(credit.id).url}>
                                        Void &amp; Reissue
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />
                {credit.status === 'voided' && (
                    <Alert>
                        <AlertTitle>Credit note voided</AlertTitle>
                        <AlertDescription>
                            {credit.void_date} — {credit.void_reason}. Its
                            allocations have been reversed.
                        </AlertDescription>
                    </Alert>
                )}
                <CreditNoteActions {...props} />
                {credit.reissue_source && (
                    <Alert>
                        <AlertTitle>Replacement credit note</AlertTitle>
                        <AlertDescription>
                            <p>
                                Replaces{' '}
                                <Link
                                    className="underline"
                                    href={show(credit.reissue_source.id).url}
                                >
                                    {credit.reissue_source.number}
                                </Link>
                                .
                            </p>
                            <p>{credit.reissue_reason}</p>
                            {credit.status === 'draft' && (
                                <p>
                                    Review this draft and approve it before
                                    issuing or emailing it. Previous credit uses
                                    are not copied.
                                </p>
                            )}
                        </AlertDescription>
                    </Alert>
                )}
                {credit.reissue_replacement && (
                    <Alert>
                        <AlertTitle>
                            This credit note has been replaced
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                <Link
                                    className="underline"
                                    href={
                                        show(credit.reissue_replacement.id).url
                                    }
                                >
                                    Open {credit.reissue_replacement.number}
                                </Link>
                                . The original issued amounts and history are
                                retained.
                            </p>
                        </AlertDescription>
                    </Alert>
                )}
                {delivery && (
                    <Alert
                        variant={
                            delivery.status === 'failed'
                                ? 'destructive'
                                : 'default'
                        }
                    >
                        <AlertTitle>
                            {delivery.status === 'failed'
                                ? 'Email delivery failed'
                                : delivery.status === 'sent'
                                  ? 'Email sent'
                                  : 'Email queued'}
                        </AlertTitle>
                        <AlertDescription>
                            {delivery.status === 'failed' ? (
                                <>
                                    {`The PDF could not be sent to ${delivery.recipient}. `}
                                    {delivery.last_error && (
                                        <span>{delivery.last_error} </span>
                                    )}
                                    Open Send by email again to start a new
                                    attempt.
                                </>
                            ) : delivery.status === 'sent' ? (
                                `Sent to ${delivery.recipient}.`
                            ) : (
                                `Waiting to send the PDF to ${delivery.recipient}. This status will update automatically.`
                            )}
                        </AlertDescription>
                    </Alert>
                )}
                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>Credit details</CardTitle>
                    </CardHeader>
                    <CardContent className="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="flex min-w-0 flex-col gap-2 text-sm">
                            <p>
                                Original invoice:{' '}
                                <Link
                                    href={
                                        invoiceShow(credit.source_invoice.id)
                                            .url
                                    }
                                    className="underline underline-offset-4"
                                >
                                    {credit.source_invoice.number ??
                                        `#${credit.source_invoice.id}`}
                                </Link>
                            </p>
                            <p>Issue date: {credit.issue_date}</p>
                            <p className="break-words whitespace-pre-wrap">
                                Reason: {credit.reason}
                            </p>
                        </div>
                        <dl className="grid grid-cols-2 gap-2 text-sm">
                            <dt>Net reduction</dt>
                            <dd className="text-right">
                                <Money amount={credit.net_centavos / 100} />
                            </dd>
                            <dt>Tax reduction</dt>
                            <dd className="text-right">
                                <Money amount={credit.tax_centavos / 100} />
                            </dd>
                            <dt className="font-medium">Total credit</dt>
                            <dd className="text-right font-medium">
                                <Money amount={credit.total_centavos / 100} />
                            </dd>
                            {credit.status === 'approved' && (
                                <>
                                    <dt>Used credit</dt>
                                    <dd className="text-right">
                                        <Money
                                            amount={
                                                credit.allocated_centavos / 100
                                            }
                                        />
                                    </dd>
                                    <dt>Available credit</dt>
                                    <dd className="text-right">
                                        <Money
                                            amount={
                                                credit.available_centavos / 100
                                            }
                                        />
                                    </dd>
                                </>
                            )}
                        </dl>
                    </CardContent>
                </Card>
                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>Original charges credited</CardTitle>
                    </CardHeader>
                    <CardContent className="max-w-full min-w-0 overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Charge</TableHead>
                                    <TableHead className="text-right">
                                        Net
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Tax
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Credit
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {credit.lines.map((line) => (
                                    <TableRow key={line.id}>
                                        <TableCell>
                                            {line.description}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Money
                                                amount={line.net_centavos / 100}
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Money
                                                amount={line.tax_centavos / 100}
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Money
                                                amount={
                                                    line.total_centavos / 100
                                                }
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>Credit use history</CardTitle>
                    </CardHeader>
                    <CardContent className="min-w-0">
                        {credit.allocations.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No credit has been applied to an invoice.
                            </p>
                        ) : (
                            <div className="max-w-full min-w-0 overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Date</TableHead>
                                            <TableHead>Invoice</TableHead>
                                            <TableHead className="text-right">
                                                Amount
                                            </TableHead>
                                            <TableHead>Status</TableHead>
                                            {credit.can.reverse_allocation && (
                                                <TableHead>Action</TableHead>
                                            )}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {credit.allocations.map(
                                            (allocation) => (
                                                <TableRow key={allocation.id}>
                                                    <TableCell>
                                                        {
                                                            allocation.allocation_date
                                                        }
                                                    </TableCell>
                                                    <TableCell>
                                                        <Link
                                                            href={
                                                                invoiceShow(
                                                                    allocation.invoice_id,
                                                                ).url
                                                            }
                                                            className="underline underline-offset-4"
                                                        >
                                                            {allocation.invoice_number ??
                                                                `#${allocation.invoice_id}`}
                                                        </Link>
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <Money
                                                            amount={
                                                                allocation.amount_centavos /
                                                                100
                                                            }
                                                        />
                                                    </TableCell>
                                                    <TableCell>
                                                        {allocation.reversal_date
                                                            ? `Reversed ${allocation.reversal_date}`
                                                            : 'Applied'}
                                                    </TableCell>
                                                    {credit.can
                                                        .reverse_allocation && (
                                                        <TableCell>
                                                            {!allocation.reversal_date &&
                                                                credit.status ===
                                                                    'approved' && (
                                                                    <CreditAllocationReversal
                                                                        minimumDate={creditNoteActivityDate(
                                                                            credit,
                                                                        )}
                                                                        creditId={
                                                                            credit.id
                                                                        }
                                                                        revision={
                                                                            credit.revision
                                                                        }
                                                                        allocationId={
                                                                            allocation.id
                                                                        }
                                                                        invoiceNumber={
                                                                            allocation.invoice_number ??
                                                                            `#${allocation.invoice_id}`
                                                                        }
                                                                        appliedOn={
                                                                            allocation.allocation_date
                                                                        }
                                                                        amount={
                                                                            allocation.amount_centavos
                                                                        }
                                                                        today={
                                                                            props.today
                                                                        }
                                                                    />
                                                                )}
                                                        </TableCell>
                                                    )}
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>
                {(credit.approved_at || credit.sent_at) && (
                    <div className="flex flex-col gap-1 text-xs text-muted-foreground">
                        {credit.approved_at && (
                            <p>Approved: {credit.approved_at}</p>
                        )}
                        {credit.sent_at && (
                            <p>
                                Last email: {credit.sent_at} to {credit.sent_to}
                            </p>
                        )}
                    </div>
                )}
            </PageContainer>
        </RecordCurrency>
    );
}

CreditNoteShow.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Credit notes', href: '/admin/credit-notes' },
        { title: 'Details', href: '#' },
    ],
};
