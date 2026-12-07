import { useForm } from '@inertiajs/react';
import { Loader2, Mail } from 'lucide-react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { RecordCurrency } from '@/components/record-currency';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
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
import { useCurrency } from '@/contexts/currency-context';
import { send } from '@/routes/admin/invoices';
import type { CurrencyCode } from '@/types/currency';

export interface InvoiceEmailTarget {
    id: number;
    number: string | null;
    total_centavos: number;
    currency?: CurrencyCode;
    sent_at: string | null;
    sent_to: string | null;
    contact: { name: string; email: string | null } | null;
}

interface InvoiceEmailDialogProps {
    invoice: InvoiceEmailTarget;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export function InvoiceEmailDialog({
    invoice,
    open,
    onOpenChange,
}: InvoiceEmailDialogProps) {
    const emailId = useId();
    const currency = useCurrency();
    const resend = invoice.sent_at !== null;
    const form = useForm<{
        email: string;
        intent: 'initial' | 'resend';
        send?: string;
    }>({
        email: invoice.sent_to ?? invoice.contact?.email ?? '',
        intent: resend ? 'resend' : 'initial',
    });

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!form.processing) {
                    onOpenChange(next);
                }
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="break-words">
                        {resend ? 'Resend' : 'Send'}{' '}
                        {invoice.number ?? 'invoice'}
                    </DialogTitle>
                    <DialogDescription>
                        Review the recipient before emailing the invoice PDF and
                        payment link.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="flex flex-col gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (form.processing) {
                            return;
                        }

                        form.post(send({ invoice: invoice.id }).url, {
                            preserveScroll: true,
                            onSuccess: () => onOpenChange(false),
                        });
                    }}
                >
                    <div className="flex flex-wrap items-baseline justify-between gap-2 rounded-md bg-muted/50 p-3 text-sm">
                        <span className="min-w-0 break-words">
                            {invoice.contact?.name ?? 'Customer'}
                        </span>
                        <RecordCurrency
                            currency={invoice.currency ?? currency.code}
                        >
                            <Money amount={invoice.total_centavos / 100} />
                        </RecordCurrency>
                    </div>
                    <div className="flex flex-col gap-2">
                        <Label htmlFor={emailId}>Send to</Label>
                        <Input
                            id={emailId}
                            type="email"
                            required
                            autoComplete="email"
                            maxLength={160}
                            value={form.data.email}
                            disabled={form.processing}
                            aria-invalid={Boolean(form.errors.email)}
                            aria-describedby={
                                form.errors.email
                                    ? `${emailId}-error`
                                    : undefined
                            }
                            onChange={(event) => {
                                form.setData('email', event.target.value);
                                form.clearErrors('email', 'send');
                            }}
                        />
                        <InputError
                            id={`${emailId}-error`}
                            message={form.errors.email}
                        />
                        <p className="text-xs text-muted-foreground">
                            {invoice.contact?.email
                                ? 'Changing this address applies to this email only.'
                                : 'No email address is saved for this contact. Enter one for this email only.'}
                        </p>
                        {invoice.sent_to && (
                            <p className="text-xs break-all text-muted-foreground">
                                Last send requested to {invoice.sent_to}.
                            </p>
                        )}
                    </div>
                    {form.errors.send && (
                        <Alert variant="destructive">
                            <AlertDescription>
                                {form.errors.send}
                            </AlertDescription>
                        </Alert>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                form.processing || form.data.email.trim() === ''
                            }
                        >
                            {form.processing ? (
                                <Loader2 className="size-4 animate-spin" />
                            ) : (
                                <Mail className="size-4" />
                            )}
                            {form.processing
                                ? 'Sending…'
                                : resend
                                  ? 'Resend invoice'
                                  : 'Send invoice'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
