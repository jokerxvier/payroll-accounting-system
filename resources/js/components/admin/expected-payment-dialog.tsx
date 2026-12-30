import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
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
import { expectedPayment } from '@/routes/admin/invoices';
import type { InvoiceRow, InvoiceType } from '@/types';

/** What the date is called: customers are expected to pay, bills are planned. */
export function expectedPaymentLabel(type: InvoiceType): string {
    return type === 'sales' ? 'Expected date' : 'Planned date';
}

interface ExpectedPaymentDialogProps {
    invoice: Pick<
        InvoiceRow,
        | 'id'
        | 'type'
        | 'number'
        | 'due_date'
        | 'expected_payment_date'
        | 'expected_payment_note'
    >;
    onClose: () => void;
}

/** Mount it to open it, so each document starts from its own saved values. */
export function ExpectedPaymentDialog({
    invoice,
    onClose,
}: ExpectedPaymentDialogProps) {
    const id = useId();
    const isSales = invoice.type === 'sales';
    const label = expectedPaymentLabel(invoice.type);
    const form = useForm({
        expected_payment_date: invoice.expected_payment_date ?? '',
        expected_payment_note: invoice.expected_payment_note ?? '',
    });

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) {
                    onClose();
                }
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="break-words">
                        {label} for{' '}
                        {invoice.number ??
                            (isSales ? 'this invoice' : 'this bill')}
                    </DialogTitle>
                    <DialogDescription>
                        {isSales
                            ? 'When you expect the customer to pay.'
                            : 'When you plan to pay the supplier.'}{' '}
                        Optional, and for your team only.{' '}
                        {invoice.due_date
                            ? `The due date stays ${invoice.due_date}.`
                            : 'It does not set a due date.'}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="flex flex-col gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (form.processing) {
                            return;
                        }

                        form.put(expectedPayment({ invoice: invoice.id }).url, {
                            preserveScroll: true,
                            onSuccess: onClose,
                        });
                    }}
                >
                    <div className="flex flex-col gap-2">
                        <Label htmlFor={`${id}-date`}>{label}</Label>
                        <DatePicker
                            id={`${id}-date`}
                            value={form.data.expected_payment_date}
                            onChange={(value) =>
                                form.setData('expected_payment_date', value)
                            }
                            placeholder="No date"
                            disabled={form.processing}
                            ariaInvalid={Boolean(
                                form.errors.expected_payment_date,
                            )}
                        />
                        <InputError
                            message={form.errors.expected_payment_date}
                        />
                    </div>
                    <div className="flex flex-col gap-2">
                        <Label htmlFor={`${id}-note`}>Note</Label>
                        <Input
                            id={`${id}-note`}
                            value={form.data.expected_payment_note}
                            maxLength={500}
                            disabled={form.processing}
                            aria-invalid={Boolean(
                                form.errors.expected_payment_note,
                            )}
                            onChange={(event) =>
                                form.setData(
                                    'expected_payment_note',
                                    event.target.value,
                                )
                            }
                        />
                        <InputError
                            message={form.errors.expected_payment_note}
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <Loader2 className="size-4 animate-spin" />
                            )}
                            {form.processing ? 'Saving…' : 'Save'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
