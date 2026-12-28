import { useForm, usePoll } from '@inertiajs/react';
import { Download, Eye, Mail, Printer, ReceiptText } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Money } from '@/components/money';
import { RecordCurrency } from '@/components/record-currency';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { createEmailIntentKey } from '@/lib/email-intent';
import {
    pdf,
    preview,
    send,
    store,
} from '@/routes/admin/payments/acknowledgement';
import type { PaymentDetail } from '@/types/payment';

export function PaymentAcknowledgement({
    payment,
}: {
    payment: PaymentDetail;
}) {
    const acknowledgement = payment.acknowledgement;
    const creation = useForm({});
    const email = useForm({
        email: payment.contact?.email ?? '',
        idempotency_key: '',
    });
    const [emailOpen, setEmailOpen] = useState(false);
    const isVoided = acknowledgement?.is_voided || payment.status === 'voided';
    const canCreate =
        payment.type === 'receipt' &&
        payment.status === 'posted' &&
        payment.can.create_acknowledgement &&
        !acknowledgement;
    const canSend =
        !!acknowledgement?.can.send && payment.status === 'posted' && !isVoided;
    const delivery = acknowledgement?.latest_delivery;
    const creationError = Object.values(creation.errors).join(' ');
    const sendError = Object.entries(email.errors)
        .filter(([key]) => key !== 'email')
        .map(([, error]) => error)
        .join(' ');

    const openEmail = () => {
        if (!canSend) {
            return;
        }

        email.clearErrors();
        email.setData('email', payment.contact?.email ?? '');
        email.setData('idempotency_key', createEmailIntentKey());
        setEmailOpen(true);
    };
    const sendEmail = (event: FormEvent) => {
        event.preventDefault();

        if (!canSend || !email.data.email.trim() || email.processing) {
            return;
        }

        email.post(send(payment.id).url, {
            preserveScroll: true,
            onSuccess: () => setEmailOpen(false),
        });
    };

    if (payment.type !== 'receipt') {
        return null;
    }

    return (
        <Card>
            <CardHeader>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle>Payment receipt</CardTitle>
                    {acknowledgement && (
                        <Badge variant={isVoided ? 'destructive' : 'secondary'}>
                            {isVoided ? 'VOID' : 'Issued'}
                        </Badge>
                    )}
                </div>
                <CardDescription>
                    {acknowledgement
                        ? `Saved record of this customer payment. Amounts in ${acknowledgement.currency}.`
                        : 'Create a PDF record of the posted customer payment. Creating it does not record another payment or send an email.'}
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {acknowledgement ? (
                    <RecordCurrency
                        currency={acknowledgement.currency}
                        display={acknowledgement.currency_display}
                    >
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div className="space-y-1 text-sm">
                                <p className="font-mono font-medium">
                                    {acknowledgement.number}
                                </p>
                                <p>Issued: {acknowledgement.issue_date}</p>
                                <p>
                                    Payment date: {acknowledgement.payment_date}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {acknowledgement.can.download && (
                                    <>
                                        <Button asChild variant="outline">
                                            <a
                                                href={
                                                    pdf(payment.id, {
                                                        query: { inline: 1 },
                                                    }).url
                                                }
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <Printer className="mr-2 h-4 w-4" />
                                                Preview and print
                                            </a>
                                        </Button>
                                        <Button asChild variant="outline">
                                            <a href={pdf(payment.id).url}>
                                                <Download className="mr-2 h-4 w-4" />
                                                Download PDF
                                            </a>
                                        </Button>
                                    </>
                                )}
                                {canSend && (
                                    <Button
                                        variant="outline"
                                        onClick={openEmail}
                                    >
                                        <Mail className="mr-2 h-4 w-4" />
                                        Send by email
                                    </Button>
                                )}
                            </div>
                        </div>
                        <dl className="grid gap-4 text-sm sm:grid-cols-3">
                            <div>
                                <dt className="text-muted-foreground">
                                    Received when issued
                                </dt>
                                <dd className="mt-1">
                                    <Money
                                        amount={
                                            acknowledgement.amount_centavos /
                                            100
                                        }
                                    />
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Applied when issued
                                </dt>
                                <dd className="mt-1">
                                    <Money
                                        amount={
                                            acknowledgement.allocated_centavos /
                                            100
                                        }
                                    />
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Advance when issued
                                </dt>
                                <dd className="mt-1">
                                    <Money
                                        amount={
                                            acknowledgement.unallocated_centavos /
                                            100
                                        }
                                    />
                                </dd>
                            </div>
                        </dl>
                        {isVoided && (
                            <Alert>
                                <AlertTitle>Payment voided</AlertTitle>
                                <AlertDescription>
                                    The receipt is retained with a VOID mark. It
                                    cannot be sent by email.
                                </AlertDescription>
                            </Alert>
                        )}
                        {delivery && (
                            <Alert>
                                <AlertTitle>
                                    {delivery.status === 'queued'
                                        ? 'Email queued'
                                        : delivery.status === 'sent'
                                          ? 'Email sent'
                                          : delivery.status === 'failed'
                                            ? 'Delivery could not be confirmed'
                                            : 'Email cancelled'}
                                </AlertTitle>
                                <AlertDescription>
                                    <p>
                                        {delivery.status === 'queued'
                                            ? `Waiting to send to ${delivery.recipient}. This status updates automatically.`
                                            : delivery.status === 'sent'
                                              ? `Sent to ${delivery.recipient}.`
                                              : delivery.status === 'failed'
                                                ? `Delivery to ${delivery.recipient} could not be confirmed.`
                                                : `The email to ${delivery.recipient} was not sent.`}
                                    </p>
                                    {delivery.last_error &&
                                        delivery.status !== 'sent' && (
                                            <p>{delivery.last_error}</p>
                                        )}
                                    {delivery.status === 'failed' &&
                                        canSend && (
                                            <p>
                                                Check with the recipient before
                                                starting another send attempt.
                                            </p>
                                        )}
                                </AlertDescription>
                            </Alert>
                        )}
                        {delivery?.status === 'queued' && (
                            <AcknowledgementDeliveryPoll />
                        )}
                    </RecordCurrency>
                ) : (
                    <>
                        {payment.acknowledgement_error ? (
                            <p className="text-sm text-muted-foreground">
                                {payment.acknowledgement_error}
                            </p>
                        ) : (
                            !canCreate && (
                                <p className="text-sm text-muted-foreground">
                                    No receipt has been issued.
                                </p>
                            )
                        )}
                        {payment.status === 'draft' && (
                            <div>
                                <Button asChild variant="outline">
                                    <a
                                        href={preview(payment.id).url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Eye className="mr-2 h-4 w-4" />
                                        Preview draft
                                    </a>
                                </Button>
                            </div>
                        )}
                        {canCreate && (
                            <div>
                                <Button
                                    disabled={creation.processing}
                                    onClick={() =>
                                        creation.post(store(payment.id).url, {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    <ReceiptText className="mr-2 h-4 w-4" />
                                    {creation.processing
                                        ? 'Creating…'
                                        : 'Create receipt'}
                                </Button>
                            </div>
                        )}
                    </>
                )}
                {creationError && (
                    <Alert>
                        <AlertDescription>{creationError}</AlertDescription>
                    </Alert>
                )}
            </CardContent>
            <Dialog
                open={emailOpen && canSend}
                onOpenChange={(open) => {
                    if (!email.processing) {
                        setEmailOpen(open);
                    }
                }}
            >
                <DialogContent>
                    <form onSubmit={sendEmail} className="flex flex-col gap-4">
                        <DialogHeader>
                            <DialogTitle>
                                Email{' '}
                                {acknowledgement?.number ?? 'payment receipt'}
                            </DialogTitle>
                            <DialogDescription>
                                Send the saved receipt PDF to this address.
                                Creating a receipt never sends it automatically.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="acknowledgement-email">
                                Recipient email
                            </Label>
                            <Input
                                id="acknowledgement-email"
                                type="email"
                                required
                                maxLength={254}
                                value={email.data.email}
                                onChange={(event) => {
                                    email.setData('email', event.target.value);
                                    email.clearErrors('email');
                                }}
                                aria-invalid={!!email.errors.email}
                                aria-describedby={
                                    email.errors.email
                                        ? 'acknowledgement-email-error'
                                        : undefined
                                }
                                disabled={email.processing}
                            />
                            {email.errors.email && (
                                <p
                                    id="acknowledgement-email-error"
                                    className="text-sm text-destructive"
                                >
                                    {email.errors.email}
                                </p>
                            )}
                        </div>
                        {sendError && (
                            <Alert>
                                <AlertDescription>{sendError}</AlertDescription>
                            </Alert>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={email.processing}
                                onClick={() => setEmailOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    email.processing || !email.data.email.trim()
                                }
                            >
                                {email.processing ? 'Sending…' : 'Send PDF'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </Card>
    );
}

function AcknowledgementDeliveryPoll() {
    usePoll(5000, { only: ['payment'] });

    return null;
}
