import { useForm, usePoll } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { formatDate } from '@/lib/format-date';
import { send } from '@/routes/admin/reports/contact-statements';
import type {
    ContactStatementDelivery,
    ContactStatementShowProps,
} from '@/types/contact-statement';

const statusLabels: Record<ContactStatementDelivery['status'], string> = {
    queued: 'Queued',
    sending: 'Sending',
    sent: 'Sent',
    failed: 'Delivery not confirmed',
};

export function ContactStatementEmail({
    statement,
    canSend,
}: {
    statement: ContactStatementShowProps['statement'];
    canSend: boolean;
}) {
    const email = useForm({
        email: statement.recipient_email ?? '',
        idempotency_key: '',
    });
    const [open, setOpen] = useState(false);
    const deliveries = statement.deliveries;
    const pending = deliveries.some(
        (delivery) =>
            delivery.status === 'queued' || delivery.status === 'sending',
    );
    const sendError = Object.entries(email.errors)
        .filter(([field]) => field !== 'email')
        .map(([, error]) => error)
        .join(' ');

    const openEmail = () => {
        if (!canSend || pending) {
            return;
        }

        email.clearErrors();
        email.setData('email', statement.recipient_email ?? '');
        email.setData('idempotency_key', createEmailIntentKey());
        setOpen(true);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (
            !canSend ||
            pending ||
            email.processing ||
            !email.data.email.trim()
        ) {
            return;
        }

        email.post(send({ statement: statement.id }).url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Card className="print:hidden">
            <CardHeader>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1.5">
                        <CardTitle>Statement email</CardTitle>
                        <CardDescription>
                            Send this saved PDF. Later transactions do not
                            change its figures.
                        </CardDescription>
                    </div>
                    {canSend && (
                        <Button
                            variant="outline"
                            onClick={openEmail}
                            disabled={pending}
                        >
                            <Mail className="mr-2 size-4" />
                            {deliveries.length ? 'Send again' : 'Send by email'}
                        </Button>
                    )}
                </div>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {pending && (
                    <p role="status" className="text-sm text-muted-foreground">
                        The statement email is queued or sending. Its status
                        will update automatically.
                    </p>
                )}
                {deliveries.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No email has been requested for this statement.
                    </p>
                ) : (
                    <ul
                        className="divide-y rounded-md border"
                        aria-label="Statement email history"
                    >
                        {deliveries.map((delivery) => (
                            <li
                                key={delivery.id}
                                className="flex flex-col gap-2 p-3 text-sm"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="min-w-0 break-all">
                                        {delivery.recipient}
                                    </span>
                                    <Badge
                                        variant={
                                            delivery.status === 'failed'
                                                ? 'destructive'
                                                : 'secondary'
                                        }
                                    >
                                        {statusLabels[delivery.status]}
                                    </Badge>
                                </div>
                                <p className="text-muted-foreground">
                                    Requested {formatDate(delivery.queued_at)}
                                    {delivery.sent_at
                                        ? ` · Sent ${formatDate(delivery.sent_at)}`
                                        : ''}
                                </p>
                                {delivery.last_error && (
                                    <p
                                        role="status"
                                        className="text-muted-foreground"
                                    >
                                        {delivery.last_error}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {deliveries.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        Showing the latest ten requests. Sent means the mail
                        service accepted the message; inbox receipt is not
                        confirmed.
                    </p>
                )}
                {pending && <StatementEmailPoll />}
            </CardContent>
            <Dialog
                open={open && canSend}
                onOpenChange={(value) => {
                    if (!email.processing) {
                        setOpen(value);
                    }
                }}
            >
                <DialogContent>
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <DialogHeader>
                            <DialogTitle>Email {statement.number}</DialogTitle>
                            <DialogDescription>
                                {deliveries.length > 0
                                    ? 'This creates a new send request. Check the previous delivery result before sending again. '
                                    : ''}
                                The attachment is the saved statement PDF for{' '}
                                {formatDate(statement.from)} –{' '}
                                {formatDate(statement.to)}.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="statement-recipient-email">
                                Recipient email
                            </Label>
                            <Input
                                id="statement-recipient-email"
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
                                        ? 'statement-recipient-error'
                                        : undefined
                                }
                                disabled={email.processing}
                            />
                            {email.errors.email && (
                                <p
                                    id="statement-recipient-error"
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
                                onClick={() => setOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    email.processing ||
                                    pending ||
                                    !email.data.email.trim()
                                }
                            >
                                {email.processing ? 'Queuing…' : 'Send PDF'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </Card>
    );
}

function StatementEmailPoll() {
    usePoll(5000, { only: ['statement'] });

    return null;
}
