import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { CreditNoteAmountInput } from '@/components/admin/credit-note-amount-input';
import {
    creditNoteActivityDate,
    latestCreditDate,
} from '@/components/admin/credit-note-dates';
import { creditNoteEmailIntent } from '@/components/admin/credit-note-email-intent';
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
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { amountInputToCentavos } from '@/lib/money-input';
import {
    allocate,
    approve,
    send,
    voidMethod,
} from '@/routes/admin/credit-notes';
import type { CreditNoteShowProps } from '@/types/credit-note';

export function CreditNoteActions({
    credit_note: credit,
    eligible_invoices,
    today,
}: CreditNoteShowProps) {
    const [mode, setMode] = useState<
        'approve' | 'allocate' | 'void' | 'send' | null
    >(null);
    const [processing, setProcessing] = useState(false);
    const [approvalError, setApprovalError] = useState('');
    const [rawAmount, setRawAmount] = useState('');
    const latestActivity = creditNoteActivityDate(credit);
    const allocation = useForm({
        invoice_id: eligible_invoices[0]?.id ?? 0,
        amount_centavos: 0,
        allocation_date: latestCreditDate(
            today,
            latestActivity,
            eligible_invoices[0]?.issue_date,
        ),
        revision: credit.revision,
    });
    const cancellation = useForm({
        void_date: latestCreditDate(today, latestActivity),
        reason: '',
        revision: credit.revision,
    });
    const email = useForm({
        email: credit.sent_to ?? credit.contact_email ?? '',
        idempotency_key: '',
        revision: credit.revision,
    });
    const target = eligible_invoices.find(
        (invoice) => invoice.id === allocation.data.invoice_id,
    );
    const maxAllocation = Math.min(
        credit.available_centavos,
        target?.balance_due_centavos ?? 0,
    );
    const allocationValid =
        !!target &&
        Number.isSafeInteger(allocation.data.amount_centavos) &&
        allocation.data.amount_centavos > 0 &&
        allocation.data.amount_centavos <= maxAllocation &&
        !!allocation.data.allocation_date;
    const busy =
        processing ||
        allocation.processing ||
        cancellation.processing ||
        email.processing;
    const error =
        mode === 'approve'
            ? approvalError
            : Object.values(
                  mode === 'allocate'
                      ? allocation.errors
                      : mode === 'void'
                        ? cancellation.errors
                        : email.errors,
              ).join(' ');
    const close = () => {
        if (!busy) {
            setMode(null);
        }
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => setMode(null),
        };

        if (mode === 'allocate' && allocationValid) {
            allocation.post(allocate(credit.id).url, options);
        }

        if (
            mode === 'void' &&
            cancellation.data.reason.trim() &&
            cancellation.data.void_date
        ) {
            cancellation.post(voidMethod(credit.id).url, options);
        }

        if (mode === 'send' && email.data.email.trim()) {
            email.post(send(credit.id).url, options);
        }

        if (mode === 'approve') {
            setProcessing(true);
            setApprovalError('');
            router.post(
                approve(credit.id).url,
                { revision: credit.revision },
                {
                    ...options,
                    onError: (errors) =>
                        setApprovalError(Object.values(errors).join(' ')),
                    onFinish: () => setProcessing(false),
                },
            );
        }
    };
    const title =
        mode === 'approve'
            ? 'Approve and issue this credit?'
            : mode === 'allocate'
              ? 'Use customer credit'
              : mode === 'void'
                ? 'Void this credit note?'
                : 'Email credit note';

    return (
        <>
            <div className="flex flex-wrap gap-2">
                {credit.can.approve && credit.status === 'draft' && (
                    <Button
                        onClick={() => {
                            setApprovalError('');
                            setMode('approve');
                        }}
                    >
                        Approve &amp; Issue
                    </Button>
                )}
                {credit.can.allocate &&
                    credit.status === 'approved' &&
                    credit.available_centavos > 0 && (
                        <Button
                            variant="outline"
                            onClick={() => {
                                allocation.clearErrors();
                                allocation.setData('revision', credit.revision);
                                allocation.setData(
                                    'allocation_date',
                                    latestCreditDate(
                                        allocation.data.allocation_date,
                                        latestActivity,
                                        target?.issue_date,
                                    ),
                                );
                                setMode('allocate');
                            }}
                        >
                            Use credit
                        </Button>
                    )}
                {credit.can.send && (
                    <Button
                        variant="outline"
                        onClick={() => {
                            email.clearErrors();
                            email.setData('revision', credit.revision);
                            email.setData(
                                'idempotency_key',
                                creditNoteEmailIntent(),
                            );
                            setMode('send');
                        }}
                    >
                        Send by email
                    </Button>
                )}
                {credit.can.void && credit.status === 'approved' && (
                    <Button
                        variant="outline"
                        onClick={() => {
                            cancellation.clearErrors();
                            cancellation.setData('revision', credit.revision);
                            cancellation.setData(
                                'void_date',
                                latestCreditDate(
                                    cancellation.data.void_date,
                                    latestActivity,
                                ),
                            );
                            setMode('void');
                        }}
                    >
                        Void credit note
                    </Button>
                )}
            </div>
            <Dialog
                open={mode !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        close();
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <DialogHeader>
                            <DialogTitle>{title}</DialogTitle>
                            <DialogDescription>
                                {mode === 'approve'
                                    ? 'Issue the saved amounts and apply credit to the original invoice’s unpaid balance. Any remainder stays available to this customer. No cash refund is recorded.'
                                    : mode === 'allocate'
                                      ? 'Choose an eligible invoice for the same customer and currency. This settles an amount due without recording another cash payment.'
                                      : mode === 'void'
                                        ? 'Reverse this credit and its active uses together. Original documents and cash payments remain unchanged.'
                                        : 'Send the issued PDF to this address. Saving or approving a credit does not send email automatically.'}
                            </DialogDescription>
                        </DialogHeader>
                        {mode === 'approve' && (
                            <dl className="grid grid-cols-2 gap-2 text-sm">
                                <dt>Net reduction</dt>
                                <dd className="text-right">
                                    <Money amount={credit.net_centavos / 100} />
                                </dd>
                                <dt>Tax reduction</dt>
                                <dd className="text-right">
                                    <Money amount={credit.tax_centavos / 100} />
                                </dd>
                                <dt>Total credit</dt>
                                <dd className="text-right font-medium">
                                    <Money
                                        amount={credit.total_centavos / 100}
                                    />
                                </dd>
                            </dl>
                        )}
                        {mode === 'allocate' && (
                            <>
                                <p className="text-sm">
                                    Available customer credit:{' '}
                                    <Money
                                        amount={credit.available_centavos / 100}
                                    />
                                </p>
                                {eligible_invoices.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No eligible unpaid invoices are
                                        available for this customer.
                                    </p>
                                ) : (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="credit-target">
                                                Invoice
                                            </Label>
                                            <Select
                                                value={String(
                                                    allocation.data.invoice_id,
                                                )}
                                                onValueChange={(value) => {
                                                    allocation.setData(
                                                        'invoice_id',
                                                        Number(value),
                                                    );
                                                    allocation.setData(
                                                        'allocation_date',
                                                        latestCreditDate(
                                                            allocation.data
                                                                .allocation_date,
                                                            latestActivity,
                                                            eligible_invoices.find(
                                                                (invoice) =>
                                                                    invoice.id ===
                                                                    Number(
                                                                        value,
                                                                    ),
                                                            )?.issue_date,
                                                        ),
                                                    );
                                                }}
                                            >
                                                <SelectTrigger id="credit-target">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectGroup>
                                                        {eligible_invoices.map(
                                                            (invoice) => (
                                                                <SelectItem
                                                                    key={
                                                                        invoice.id
                                                                    }
                                                                    value={String(
                                                                        invoice.id,
                                                                    )}
                                                                >
                                                                    {invoice.number ??
                                                                        `Invoice #${invoice.id}`}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectGroup>
                                                </SelectContent>
                                            </Select>
                                            <p className="text-xs text-muted-foreground">
                                                Maximum use:{' '}
                                                <Money
                                                    amount={maxAllocation / 100}
                                                />
                                            </p>
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="allocation-amount">
                                                Amount to use ({credit.currency}
                                                )
                                            </Label>
                                            <CreditNoteAmountInput
                                                id="allocation-amount"
                                                value={rawAmount}
                                                onChange={(value) => {
                                                    setRawAmount(value);
                                                    allocation.setData(
                                                        'amount_centavos',
                                                        amountInputToCentavos(
                                                            value,
                                                        ),
                                                    );
                                                }}
                                                invalid={
                                                    !!allocation.errors
                                                        .amount_centavos ||
                                                    allocation.data
                                                        .amount_centavos >
                                                        maxAllocation
                                                }
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="allocation-date">
                                                Application date
                                            </Label>
                                            <DatePicker
                                                id="allocation-date"
                                                value={
                                                    allocation.data
                                                        .allocation_date
                                                }
                                                onChange={(value) =>
                                                    allocation.setData(
                                                        'allocation_date',
                                                        value,
                                                    )
                                                }
                                                ariaInvalid={
                                                    !!allocation.errors
                                                        .allocation_date
                                                }
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                On or after both document issue
                                                dates.
                                            </p>
                                        </div>
                                    </>
                                )}
                            </>
                        )}
                        {mode === 'void' && (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="credit-void-date">
                                        Cancellation date
                                    </Label>
                                    <DatePicker
                                        id="credit-void-date"
                                        value={cancellation.data.void_date}
                                        onChange={(value) =>
                                            cancellation.setData(
                                                'void_date',
                                                value,
                                            )
                                        }
                                        ariaInvalid={
                                            !!cancellation.errors.void_date
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="credit-void-reason">
                                        Cancellation reason
                                    </Label>
                                    <Input
                                        id="credit-void-reason"
                                        value={cancellation.data.reason}
                                        onChange={(event) =>
                                            cancellation.setData(
                                                'reason',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        maxLength={2000}
                                        aria-invalid={
                                            !!cancellation.errors.reason
                                        }
                                    />
                                </div>
                            </>
                        )}
                        {mode === 'send' && (
                            <div className="grid gap-2">
                                <Label htmlFor="credit-email">
                                    Recipient email
                                </Label>
                                <Input
                                    id="credit-email"
                                    type="email"
                                    value={email.data.email}
                                    onChange={(event) =>
                                        email.setData(
                                            'email',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={!!email.errors.email}
                                />
                            </div>
                        )}
                        {error && (
                            <Alert>
                                <AlertDescription>{error}</AlertDescription>
                            </Alert>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={close}
                                disabled={busy}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                variant={
                                    mode === 'void' ? 'destructive' : 'default'
                                }
                                disabled={
                                    busy ||
                                    (mode === 'allocate' && !allocationValid) ||
                                    (mode === 'void' &&
                                        (!cancellation.data.reason.trim() ||
                                            !cancellation.data.void_date)) ||
                                    (mode === 'send' &&
                                        !email.data.email.trim())
                                }
                            >
                                {busy
                                    ? 'Working…'
                                    : mode === 'approve'
                                      ? 'Approve & Issue'
                                      : mode === 'allocate'
                                        ? 'Apply credit'
                                        : mode === 'void'
                                          ? 'Confirm void'
                                          : 'Send PDF'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
