import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { latestCreditDate } from '@/components/admin/credit-note-dates';
import { Money } from '@/components/money';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { reverse as reverseAllocation } from '@/routes/admin/credit-notes/allocations';

export function CreditAllocationReversal({
    creditId,
    revision,
    allocationId,
    invoiceNumber,
    appliedOn,
    amount,
    today,
    minimumDate,
}: {
    creditId: number;
    revision: number;
    allocationId: number;
    invoiceNumber: string;
    appliedOn: string;
    amount: number;
    today: string;
    minimumDate?: string;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        revision,
        reversal_date: latestCreditDate(today, appliedOn, minimumDate),
        reason: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!form.data.reason.trim() || !form.data.reversal_date) {
            return;
        }

        form.post(
            reverseAllocation({
                creditNote: creditId,
                creditNoteAllocation: allocationId,
            }).url,
            { preserveScroll: true, onSuccess: () => setOpen(false) },
        );
    };

    return (
        <>
            <Button
                size="sm"
                variant="outline"
                onClick={() => {
                    form.clearErrors();
                    form.setData('revision', revision);
                    form.setData(
                        'reversal_date',
                        latestCreditDate(
                            form.data.reversal_date,
                            appliedOn,
                            minimumDate,
                        ),
                    );
                    setOpen(true);
                }}
                aria-label={`Reverse credit applied to ${invoiceNumber}`}
            >
                Reverse
            </Button>
            <Dialog
                open={open}
                onOpenChange={(value) => {
                    if (!form.processing) {
                        setOpen(value);
                    }
                }}
            >
                <DialogContent>
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <DialogHeader>
                            <DialogTitle>
                                Reverse credit application?
                            </DialogTitle>
                            <DialogDescription>
                                Restore the amount due on {invoiceNumber} and
                                return this amount to available customer credit.
                                The issued credit note stays unchanged.
                            </DialogDescription>
                        </DialogHeader>
                        <p className="text-sm">
                            Amount to return: <Money amount={amount / 100} />
                        </p>
                        <div className="grid gap-2">
                            <Label htmlFor={`reverse-date-${allocationId}`}>
                                Reversal date
                            </Label>
                            <DatePicker
                                id={`reverse-date-${allocationId}`}
                                value={form.data.reversal_date}
                                onChange={(value) =>
                                    form.setData('reversal_date', value)
                                }
                                ariaInvalid={!!form.errors.reversal_date}
                            />
                            <p className="text-xs text-muted-foreground">
                                On or after the application date, {appliedOn}.
                            </p>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={`reverse-reason-${allocationId}`}>
                                Reason for reversal
                            </Label>
                            <Input
                                id={`reverse-reason-${allocationId}`}
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                                required
                                maxLength={2000}
                                aria-invalid={!!form.errors.reason}
                            />
                        </div>
                        {Object.keys(form.errors).length > 0 && (
                            <Alert>
                                <AlertDescription>
                                    {Object.values(form.errors).join(' ')}
                                </AlertDescription>
                            </Alert>
                        )}
                        <DialogFooter>
                            <Button
                                variant="outline"
                                type="button"
                                onClick={() => setOpen(false)}
                                disabled={form.processing}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    !form.data.reason.trim() ||
                                    !form.data.reversal_date
                                }
                            >
                                {form.processing
                                    ? 'Reversing…'
                                    : 'Reverse application'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
