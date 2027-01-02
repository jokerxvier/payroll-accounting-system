import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Ban,
    Check,
    CheckCircle2,
    Files,
    Link as LinkIcon,
    Mail,
    Pencil,
    Printer,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { BillAttachments } from '@/components/admin/bill-attachments';
import {
    ExpectedPaymentDialog,
    expectedPaymentLabel,
} from '@/components/admin/expected-payment-dialog';
import { InvoiceEmailDialog } from '@/components/admin/invoice-email-dialog';
import { InvoiceStatusBadge } from '@/components/admin/invoice-status-badge';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordCurrency } from '@/components/record-currency';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useClipboard } from '@/hooks/use-clipboard';
import {
    create as creditNoteCreate,
    show as creditNoteShow,
} from '@/routes/admin/credit-notes';
import {
    approve as invoiceApprove,
    edit as invoiceEdit,
    index as invoiceIndex,
    payLink as invoicePayLink,
    print as invoicePrint,
    reissue as invoiceReissue,
    show as invoiceShow,
    // Wayfinder renames the `void` route export, because `void` is a
    // reserved word in JavaScript.
    voidMethod as invoiceVoid,
} from '@/routes/admin/invoices';
import { show as journalShow } from '@/routes/admin/journal-entries';
import { show as paymentShow } from '@/routes/admin/payments';
import type { InvoiceDetail } from '@/types';

interface Props {
    invoice: InvoiceDetail;
}

export default function InvoiceShow(props: Props) {
    return (
        <RecordCurrency
            currency={props.invoice.currency}
            display={props.invoice.currency_display}
        >
            <InvoiceShowContent {...props} />
        </RecordCurrency>
    );
}

function InvoiceShowContent({ invoice }: Props) {
    const [confirmingApprove, setConfirmingApprove] = useState(false);
    const [voiding, setVoiding] = useState(false);
    const [voidReason, setVoidReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const [copyingLink, setCopyingLink] = useState(false);
    const [copiedLink, setCopiedLink] = useState(false);
    const [, copyToClipboard] = useClipboard();
    const [sending, setSending] = useState(false);
    const [scheduling, setScheduling] = useState(false);
    const isSales = invoice.type === 'sales';
    const heading = invoice.number ?? `Draft ${isSales ? 'invoice' : 'bill'}`;

    /**
     * Mint the link server-side, then put it on the clipboard.
     *
     * Send by email is the usual route to a parent now. This stays for the
     * cases email is not: a school that talks to its families over Messenger
     * or SMS, or a payer whose address bounces.
     */
    const copyPayLink = (): void => {
        setCopyingLink(true);

        router.post(
            invoicePayLink({ invoice: invoice.id }).url,
            {},
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    // From the re-rendered invoice, not from a flash. The old
                    // read was `flash.payLink`, which nothing ever set —
                    // `HandleFlashToasts` folds every flash key into `toast` —
                    // so this returned early every single time and the button
                    // did nothing at all.
                    const link = (
                        page.props.invoice as InvoiceDetail | undefined
                    )?.pay_url;

                    if (!link) {
                        toast.error('The pay link could not be built.');

                        return;
                    }

                    void copyToClipboard(link).then((copied) => {
                        if (copied) {
                            setCopiedLink(true);
                            toast.success('Pay link copied', {
                                description: link,
                            });
                            window.setTimeout(() => setCopiedLink(false), 3000);

                            return;
                        }

                        // Refusing to copy is not refusing to help: the link
                        // is now on the page under Document, where it can be
                        // selected by hand.
                        toast.info('Pay link ready — copy it below', {
                            description: link,
                        });
                    });
                },
                onFinish: () => setCopyingLink(false),
            },
        );
    };

    const handleApprove = (): void => {
        setProcessing(true);

        router.post(
            invoiceApprove({ invoice: invoice.id }).url,
            {},
            {
                onSuccess: () => setConfirmingApprove(false),
                onError: () => toast.error('Could not approve this document.'),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const handleVoid = (): void => {
        setProcessing(true);

        router.post(
            invoiceVoid({ invoice: invoice.id }).url,
            { reason: voidReason },
            {
                onSuccess: () => setVoiding(false),
                onError: () => toast.error('Could not void this document.'),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <>
            <Head title={heading} />

            <PageContainer>
                <PageHeader
                    eyebrow="ACCOUNTING"
                    title={heading}
                    description={
                        invoice.contact?.name ??
                        'No counterparty on this document.'
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button asChild variant="outline">
                                <Link
                                    href={
                                        invoiceIndex({
                                            query: { type: invoice.type },
                                        }).url
                                    }
                                >
                                    <ArrowLeft className="mr-1 h-4 w-4" />
                                    Back
                                </Link>
                            </Button>

                            {isSales && invoice.can.create_credit_note && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={
                                            creditNoteCreate({
                                                query: {
                                                    source_invoice_id:
                                                        invoice.id,
                                                },
                                            }).url
                                        }
                                    >
                                        Add Credit Note
                                    </Link>
                                </Button>
                            )}

                            {invoice.can.print ? (
                                <Button asChild variant="outline">
                                    <a
                                        href={
                                            invoicePrint({
                                                invoice: invoice.id,
                                            }).url
                                        }
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Printer className="mr-1 h-4 w-4" />
                                        Print
                                    </a>
                                </Button>
                            ) : null}

                            {invoice.can.update ? (
                                <Button asChild variant="outline">
                                    <Link
                                        href={
                                            invoiceEdit({
                                                invoice: invoice.id,
                                            }).url
                                        }
                                    >
                                        <Pencil className="mr-1 h-4 w-4" />
                                        Edit draft
                                    </Link>
                                </Button>
                            ) : null}

                            {/*
                              Mints the customer-facing link on first press
                              and copies it. Only for an issued sales invoice
                              — there is nobody to send a bill's link to, and
                              a draft has nothing to collect.
                            */}
                            {isSales &&
                            invoice.status !== 'draft' &&
                            invoice.status !== 'voided' ? (
                                <Button
                                    variant="outline"
                                    onClick={copyPayLink}
                                    disabled={copyingLink}
                                >
                                    {copiedLink ? (
                                        <Check className="mr-1 h-4 w-4" />
                                    ) : (
                                        <LinkIcon className="mr-1 h-4 w-4" />
                                    )}
                                    {copiedLink
                                        ? 'Link copied'
                                        : 'Copy pay link'}
                                </Button>
                            ) : null}

                            {/*
                              Sends the same tokenised link the copy button
                              hands over, but to an address rather than to the
                              clipboard. Sales only and issued only — the
                              policy decides, this just reads its answer.
                            */}
                            {invoice.can.send &&
                            invoice.status !== 'draft' &&
                            invoice.status !== 'voided' ? (
                                <Button
                                    variant="outline"
                                    onClick={() => {
                                        setSending(true);
                                    }}
                                >
                                    <Mail className="mr-1 h-4 w-4" />
                                    {invoice.sent_at
                                        ? 'Resend invoice'
                                        : 'Send by email'}
                                </Button>
                            ) : null}

                            {invoice.can.void ? (
                                <Button
                                    variant="outline"
                                    onClick={() => setVoiding(true)}
                                >
                                    <Ban className="mr-1 h-4 w-4" />
                                    Void
                                </Button>
                            ) : null}

                            {isSales && invoice.can.reissue && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={
                                            invoiceReissue({
                                                invoice: invoice.id,
                                            }).url
                                        }
                                    >
                                        <Files className="mr-1 h-4 w-4" />
                                        Void & Reissue
                                    </Link>
                                </Button>
                            )}

                            {invoice.can.approve ? (
                                <Button
                                    onClick={() => setConfirmingApprove(true)}
                                >
                                    <CheckCircle2 className="mr-1 h-4 w-4" />
                                    Approve
                                </Button>
                            ) : null}
                        </div>
                    }
                />

                {invoice.reissue_source && (
                    <Alert>
                        <Files aria-hidden="true" />
                        <AlertTitle>Replacement invoice</AlertTitle>
                        <AlertDescription>
                            <p>
                                Replaces{' '}
                                <Link
                                    href={
                                        invoiceShow({
                                            invoice: invoice.reissue_source.id,
                                        }).url
                                    }
                                    className="underline underline-offset-4"
                                >
                                    {invoice.reissue_source.number ??
                                        `Invoice #${invoice.reissue_source.id}`}
                                </Link>
                                . The original invoice remains on record as
                                voided.
                            </p>
                            {invoice.reissue_reason && (
                                <p>Reason: {invoice.reissue_reason}</p>
                            )}
                            {invoice.status === 'draft' && (
                                <p>
                                    Review this draft and approve it before
                                    sending it to the customer.
                                </p>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                {invoice.reissue_replacement && (
                    <Alert>
                        <Files aria-hidden="true" />
                        <AlertTitle>This invoice has been replaced</AlertTitle>
                        <AlertDescription>
                            <p>
                                Replacement:{' '}
                                <Link
                                    href={
                                        invoiceShow({
                                            invoice:
                                                invoice.reissue_replacement.id,
                                        }).url
                                    }
                                    className="underline underline-offset-4"
                                >
                                    {invoice.reissue_replacement.number ??
                                        `Invoice #${invoice.reissue_replacement.id}`}
                                </Link>
                                .
                            </p>
                            {invoice.void_reason && (
                                <p>Reason: {invoice.void_reason}</p>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid min-w-0 grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="min-w-0 lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Lines</CardTitle>
                            <CardDescription>
                                Amounts shown are net of VAT. The tax is
                                totalled once, below.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <Table className="text-sm">
                                    <TableHeader>
                                        <TableRow className="bg-muted/40 hover:bg-muted/40">
                                            <TableHead className="text-xs tracking-wide text-muted-foreground uppercase">
                                                Description
                                            </TableHead>
                                            <TableHead className="text-xs tracking-wide text-muted-foreground uppercase">
                                                Account
                                            </TableHead>
                                            <TableHead className="text-right text-xs tracking-wide text-muted-foreground uppercase">
                                                Qty
                                            </TableHead>
                                            <TableHead className="text-right text-xs tracking-wide text-muted-foreground uppercase">
                                                Unit price
                                            </TableHead>
                                            <TableHead className="text-xs tracking-wide text-muted-foreground uppercase">
                                                VAT
                                            </TableHead>
                                            <TableHead className="text-right text-xs tracking-wide text-muted-foreground uppercase">
                                                Amount
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {invoice.lines.map((line) => (
                                            <TableRow key={line.id}>
                                                <TableCell>
                                                    {line.description}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs text-muted-foreground">
                                                    {line.account_code ?? '—'}
                                                </TableCell>
                                                <TableCell className="text-right tabular-nums">
                                                    {trimQuantity(
                                                        line.quantity,
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <Money
                                                        amount={
                                                            line.unit_price_centavos /
                                                            100
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell className="font-mono text-xs text-muted-foreground">
                                                    {line.tax_rate_label ?? '—'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <Money
                                                        amount={
                                                            line.line_net_centavos /
                                                            100
                                                        }
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </CardContent>
                    </Card>

                    <div className="min-w-0 space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Totals</CardTitle>
                                <CardDescription>
                                    Sales and tax amounts are shown separately
                                    for reporting.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <dl className="space-y-2 text-sm">
                                    <TotalRow
                                        label="VATable sales"
                                        centavos={
                                            invoice.vatable_sales_centavos
                                        }
                                    />
                                    <TotalRow
                                        label="VAT-exempt sales"
                                        centavos={
                                            invoice.vat_exempt_sales_centavos
                                        }
                                    />
                                    <TotalRow
                                        label="Zero-rated sales"
                                        centavos={
                                            invoice.zero_rated_sales_centavos
                                        }
                                    />
                                    <TotalRow
                                        label="VAT"
                                        centavos={invoice.vat_centavos}
                                    />
                                    <div className="flex items-center justify-between border-t pt-2 text-base font-medium">
                                        <dt>Total</dt>
                                        <dd>
                                            <Money
                                                amount={
                                                    invoice.total_centavos / 100
                                                }
                                            />
                                        </dd>
                                    </div>
                                    <TotalRow
                                        label="Cash paid"
                                        centavos={invoice.amount_paid_centavos}
                                    />
                                    {isSales && (
                                        <TotalRow
                                            label="Credit applied"
                                            centavos={
                                                invoice.amount_credited_centavos ??
                                                0
                                            }
                                        />
                                    )}
                                    <TotalRow
                                        label="Balance due"
                                        centavos={invoice.balance_due_centavos}
                                    />
                                    {isSales &&
                                        (invoice.available_customer_credit_centavos ??
                                            0) > 0 && (
                                            <TotalRow
                                                label="Available customer credit"
                                                centavos={
                                                    invoice.available_customer_credit_centavos ??
                                                    0
                                                }
                                            />
                                        )}
                                </dl>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Document</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="space-y-2 text-sm">
                                    <DetailRow label="Status">
                                        <InvoiceStatusBadge
                                            status={invoice.status}
                                        />
                                    </DetailRow>
                                    <DetailRow label="Issued">
                                        <span className="tabular-nums">
                                            {invoice.issue_date}
                                        </span>
                                    </DetailRow>
                                    <DetailRow label="Due">
                                        <span className="tabular-nums">
                                            {invoice.due_date ?? '—'}
                                        </span>
                                    </DetailRow>
                                    {(invoice.can.set_expected_payment ||
                                        invoice.expected_payment_date ||
                                        invoice.expected_payment_note) && (
                                        <DetailRow
                                            label={expectedPaymentLabel(
                                                invoice.type,
                                            )}
                                        >
                                            <span className="tabular-nums">
                                                {invoice.expected_payment_date ??
                                                    '—'}
                                            </span>
                                            {invoice.expected_payment_passed && (
                                                <span className="block text-xs text-destructive">
                                                    Date passed
                                                </span>
                                            )}
                                            {invoice.expected_payment_note && (
                                                <span className="block text-xs break-words text-muted-foreground">
                                                    {
                                                        invoice.expected_payment_note
                                                    }
                                                </span>
                                            )}
                                            {invoice.can
                                                .set_expected_payment && (
                                                <button
                                                    type="button"
                                                    className="block w-full rounded text-right text-xs underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                    onClick={() =>
                                                        setScheduling(true)
                                                    }
                                                >
                                                    {invoice.expected_payment_date ||
                                                    invoice.expected_payment_note
                                                        ? 'Change'
                                                        : 'Add date'}
                                                </button>
                                            )}
                                        </DetailRow>
                                    )}
                                    <DetailRow label="Reference">
                                        {invoice.reference ?? '—'}
                                    </DetailRow>
                                    <DetailRow label="Prices">
                                        {invoice.is_vat_inclusive
                                            ? 'VAT-inclusive'
                                            : 'VAT-exclusive'}
                                    </DetailRow>
                                    <DetailRow label="Ledger">
                                        {invoice.journal_entry ? (
                                            <Link
                                                className="font-mono text-xs underline underline-offset-4"
                                                href={
                                                    journalShow({
                                                        journalEntry:
                                                            invoice
                                                                .journal_entry
                                                                .id,
                                                    }).url
                                                }
                                            >
                                                {invoice.journal_entry
                                                    .entry_number ?? 'View'}
                                            </Link>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                Not posted
                                            </span>
                                        )}
                                    </DetailRow>
                                </dl>

                                {invoice.sent_at ? (
                                    <p className="mt-4 border-t pt-3 text-xs text-muted-foreground">
                                        {invoice.sent_to
                                            ? `Send requested to ${invoice.sent_to} on ${formatSentAt(invoice.sent_at)}. Delivery is not yet confirmed.`
                                            : `Historical send record: ${formatSentAt(invoice.sent_at)}. No recipient was recorded.`}
                                    </p>
                                ) : null}

                                {/*
                                  Shown, not just copied. A clipboard write can
                                  fail for reasons the operator cannot act on —
                                  the API does not exist outside a secure
                                  context, and this app is served over plain
                                  http on a .test domain in development — so
                                  the link has to be somewhere it can be
                                  selected by hand. It also lets someone check
                                  they are about to send the right one.
                                */}
                                {invoice.pay_url ? (
                                    <div className="mt-4 space-y-1 border-t pt-3">
                                        <p className="text-xs text-muted-foreground">
                                            Pay link
                                        </p>
                                        <p
                                            data-testid="pay-link"
                                            className="font-mono text-xs break-all text-muted-foreground select-all"
                                        >
                                            {invoice.pay_url}
                                        </p>
                                    </div>
                                ) : null}

                                {invoice.void_reason ? (
                                    <p className="mt-4 border-t pt-3 text-xs text-muted-foreground">
                                        Voided: {invoice.void_reason}
                                    </p>
                                ) : null}
                            </CardContent>
                        </Card>

                        {!!invoice.credit_notes?.length && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Credit notes</CardTitle>
                                    <CardDescription>
                                        Original documents and cash payments
                                        stay unchanged.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-3">
                                    {invoice.credit_notes.map((credit) => (
                                        <div
                                            key={credit.id}
                                            className="flex items-start justify-between gap-3 text-sm"
                                        >
                                            <div>
                                                <Link
                                                    href={
                                                        creditNoteShow(
                                                            credit.id,
                                                        ).url
                                                    }
                                                    className="underline underline-offset-4"
                                                >
                                                    {credit.number ??
                                                        `Draft #${credit.id}`}
                                                </Link>
                                                <p className="text-xs text-muted-foreground">
                                                    {credit.issue_date} ·{' '}
                                                    {credit.status ===
                                                    'approved'
                                                        ? 'Issued'
                                                        : credit.status ===
                                                            'voided'
                                                          ? 'Voided'
                                                          : 'Draft'}
                                                </p>
                                            </div>
                                            <Money
                                                amount={
                                                    credit.total_centavos / 100
                                                }
                                            />
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {invoice.payments.length > 0 ? (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Payments</CardTitle>
                                    <CardDescription>
                                        Applied to this document.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <dl className="space-y-2 text-sm">
                                        {invoice.payments.map((payment) => (
                                            <div
                                                key={payment.id}
                                                className="flex items-center justify-between gap-4"
                                            >
                                                <dt>
                                                    <Link
                                                        className="font-mono text-xs underline underline-offset-4"
                                                        href={
                                                            paymentShow({
                                                                payment:
                                                                    payment.payment_id,
                                                            }).url
                                                        }
                                                    >
                                                        {payment.reference ??
                                                            `#${payment.payment_id}`}
                                                    </Link>
                                                    <span className="ml-2 text-xs text-muted-foreground tabular-nums">
                                                        {payment.payment_date}
                                                    </span>
                                                </dt>
                                                <dd>
                                                    <Money
                                                        amount={
                                                            payment.amount_centavos /
                                                            100
                                                        }
                                                    />
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </CardContent>
                            </Card>
                        ) : null}

                        {invoice.notes ? (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Internal notes</CardTitle>
                                    <CardDescription>
                                        Not printed on the document.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="text-sm whitespace-pre-line">
                                    {invoice.notes}
                                </CardContent>
                            </Card>
                        ) : null}
                    </div>
                </div>
                {!isSales && (
                    <BillAttachments
                        invoiceId={invoice.id}
                        attachments={invoice.attachments}
                        limits={invoice.attachment_limits}
                        canUpload={
                            invoice.can.upload_attachments === true &&
                            invoice.status !== 'voided'
                        }
                    />
                )}
            </PageContainer>

            <AlertDialog
                open={confirmingApprove}
                onOpenChange={(open) => {
                    if (!open) {
                        setConfirmingApprove(false);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Approve this {isSales ? 'invoice' : 'bill'}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            This posts the document to the ledger. After that it
                            cannot be edited — correcting it means voiding it
                            and raising a replacement.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={processing}>
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            disabled={processing}
                            onClick={(event) => {
                                event.preventDefault();
                                handleApprove();
                            }}
                        >
                            {processing ? 'Approving…' : 'Approve and post'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <AlertDialog
                open={voiding}
                onOpenChange={(open) => {
                    if (!open) {
                        setVoiding(false);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Void {invoice.number ?? 'this document'}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            The ledger entry is reversed and both sides stay on
                            the books. The number is kept on record rather than
                            reused — a missing serial reads as a document issued
                            and hidden.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="void_reason">Reason</Label>
                        <Input
                            id="void_reason"
                            value={voidReason}
                            maxLength={255}
                            placeholder="Billed in error"
                            onChange={(e) => setVoidReason(e.target.value)}
                        />
                    </div>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={processing}>
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            disabled={processing}
                            onClick={(event) => {
                                event.preventDefault();
                                handleVoid();
                            }}
                        >
                            {processing ? 'Voiding…' : 'Void document'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            {scheduling && (
                <ExpectedPaymentDialog
                    invoice={invoice}
                    onClose={() => setScheduling(false)}
                />
            )}

            {sending && (
                <InvoiceEmailDialog
                    invoice={invoice}
                    open={sending}
                    onOpenChange={setSending}
                />
            )}
        </>
    );
}

/**
 * An ISO timestamp as a person reads it — '3 Sep 2026, 2:15 pm'.
 *
 * `en-GB` for the same reason the payslip pins it: `en-PH` puts the month
 * first on a long date, which disagrees with every other date on the page.
 */
function formatSentAt(iso: string): string {
    const parsed = new Date(iso);

    if (Number.isNaN(parsed.getTime())) {
        return iso;
    }

    return parsed.toLocaleString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

/** 2.5000 → 2.5, 1.0000 → 1. */
function trimQuantity(quantity: string): string {
    return quantity.includes('.') ? quantity.replace(/\.?0+$/, '') : quantity;
}

function TotalRow({ label, centavos }: { label: string; centavos: number }) {
    return (
        <div className="flex items-start justify-between gap-3">
            <dt className="min-w-0 text-muted-foreground">{label}</dt>
            <dd className="shrink-0 text-right">
                <Money amount={centavos / 100} />
            </dd>
        </div>
    );
}

function DetailRow({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex min-w-0 items-start justify-between gap-4">
            <dt className="shrink-0 text-muted-foreground">{label}</dt>
            <dd className="min-w-0 text-right break-words">{children}</dd>
        </div>
    );
}

InvoiceShow.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '#' },
        { title: 'Invoices', href: invoiceIndex().url },
        { title: 'Document', href: '#' },
    ],
};
