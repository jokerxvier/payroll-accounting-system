import { Link, useForm } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { CreditNoteAmountInput } from '@/components/admin/credit-note-amount-input';
import {
    creditNoteActivityDate,
    latestCreditDate,
} from '@/components/admin/credit-note-dates';
import { creditNotePreview } from '@/components/admin/credit-note-preview';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { RecordCurrency } from '@/components/record-currency';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    amountInputToCentavos,
    centavosToAmountInput,
} from '@/lib/money-input';
import { show, store, update } from '@/routes/admin/credit-notes';
import { store as storeReissue } from '@/routes/admin/credit-notes/reissue';
import { show as invoiceShow } from '@/routes/admin/invoices';
import type { CreditNoteFormProps } from '@/types/credit-note';

export function CreditNoteForm({
    source_invoice: source,
    credit_note: credit,
    today,
    reissuing = false,
}: CreditNoteFormProps) {
    const replacementDate = latestCreditDate(
        today,
        source.issue_date,
        credit ? creditNoteActivityDate(credit) : null,
    );
    const [rawAmount, setRawAmount] = useState(
        centavosToAmountInput(credit?.total_centavos ?? 0),
    );
    const [chooseLines, setChooseLines] = useState(
        (credit?.source_invoice_line_ids.length ?? 0) > 0,
    );
    const form = useForm({
        source_invoice_id: source.id,
        amount_centavos: credit?.total_centavos ?? 0,
        issue_date: reissuing
            ? replacementDate
            : (credit?.issue_date ??
              latestCreditDate(today, source.issue_date)),
        reason: credit?.reason ?? '',
        reissue_reason: '',
        void_date: replacementDate,
        source_invoice_line_ids:
            credit?.source_invoice_line_ids ?? ([] as number[]),
        ...(credit ? { revision: credit.revision } : {}),
    });
    const selectedLines = chooseLines
        ? source.lines.filter((line) =>
              form.data.source_invoice_line_ids.includes(line.id),
          )
        : source.lines;
    const maximum = Math.min(
        source.max_credit_centavos,
        selectedLines.reduce(
            (sum, line) =>
                sum + line.remaining_net_centavos + line.remaining_tax_centavos,
            0,
        ),
    );
    const preview = creditNotePreview(form.data.amount_centavos, selectedLines);
    const amountValid =
        Number.isSafeInteger(form.data.amount_centavos) &&
        form.data.amount_centavos > 0 &&
        form.data.amount_centavos <= maximum;
    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (
            !amountValid ||
            !form.data.reason.trim() ||
            !form.data.issue_date ||
            (reissuing &&
                (!form.data.reissue_reason.trim() ||
                    !form.data.void_date ||
                    form.data.issue_date < form.data.void_date)) ||
            (chooseLines && selectedLines.length === 0)
        ) {
            return;
        }

        if (credit && reissuing) {
            form.post(storeReissue(credit.id).url);
        } else if (credit) {
            form.put(update(credit.id).url);
        } else {
            form.post(store().url);
        }
    };
    const allErrors = Object.values(form.errors).join(' ');

    return (
        <RecordCurrency
            currency={source.currency}
            display={source.currency_display}
        >
            <form onSubmit={submit} className="flex flex-col gap-6">
                {reissuing && credit && (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                Reason for reissuing {credit.number}
                            </CardTitle>
                            <CardDescription>
                                Saving reverses the original credit and its
                                active uses, then creates a linked draft. Cash
                                payments stay unchanged. Review and approve the
                                replacement before issuing it.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="reissue_reason">
                                    Reason for reissuing
                                </Label>
                                <Input
                                    id="reissue_reason"
                                    required
                                    maxLength={2000}
                                    value={form.data.reissue_reason}
                                    onChange={(event) =>
                                        form.setData(
                                            'reissue_reason',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={!!form.errors.reissue_reason}
                                />
                                <InputError
                                    message={form.errors.reissue_reason}
                                />
                            </div>
                            <div className="flex flex-col gap-2 sm:w-56">
                                <Label htmlFor="void_date">Void date</Label>
                                <DatePicker
                                    id="void_date"
                                    value={form.data.void_date}
                                    onChange={(value) =>
                                        form.setData('void_date', value)
                                    }
                                    ariaInvalid={!!form.errors.void_date}
                                />
                                <InputError message={form.errors.void_date} />
                            </div>
                        </CardContent>
                    </Card>
                )}
                <Card>
                    <CardHeader>
                        <CardTitle>
                            Credit for{' '}
                            {source.number ?? `invoice #${source.id}`}
                        </CardTitle>
                        <CardDescription>
                            {source.contact_name ?? 'Customer'} · Amounts in{' '}
                            {source.currency}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-2 text-sm">
                        <Link
                            href={invoiceShow(source.id).url}
                            className="underline underline-offset-4"
                        >
                            View original invoice
                        </Link>
                        <p>
                            {reissuing
                                ? 'Maximum credit after voiding the original: '
                                : 'Maximum remaining credit: '}
                            <Money amount={source.max_credit_centavos / 100} />
                        </p>
                        <p className="text-muted-foreground">
                            {reissuing
                                ? 'The original credit stays unchanged until you submit this form. Its applied credit will be released; the replacement has no financial effect until approved.'
                                : 'The original invoice and previous cash payments remain unchanged. Saving a draft does not change the amount due.'}
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>
                            {reissuing
                                ? 'Replacement credit details'
                                : 'Credit details'}
                        </CardTitle>
                        <CardDescription>
                            Enter the reduction, including any original tax. The
                            saved draft shows the calculated breakdown.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="credit-amount">
                                    Credit amount ({source.currency})
                                </Label>
                                <CreditNoteAmountInput
                                    id="credit-amount"
                                    value={rawAmount}
                                    onChange={(value) => {
                                        setRawAmount(value);
                                        form.setData(
                                            'amount_centavos',
                                            amountInputToCentavos(value),
                                        );
                                    }}
                                    invalid={
                                        !!form.errors.amount_centavos ||
                                        (form.data.amount_centavos > 0 &&
                                            !amountValid)
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    Available for selected charges:{' '}
                                    <Money amount={maximum / 100} />
                                </p>
                                {form.data.amount_centavos > maximum && (
                                    <InputError message="The amount exceeds the remaining credit for these charges." />
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="credit-issue-date">
                                    Issue date
                                </Label>
                                <DatePicker
                                    id="credit-issue-date"
                                    value={form.data.issue_date}
                                    onChange={(value) =>
                                        form.setData('issue_date', value)
                                    }
                                    ariaInvalid={!!form.errors.issue_date}
                                />
                                <p className="text-xs text-muted-foreground">
                                    On or after the original invoice date,{' '}
                                    {source.issue_date}.
                                </p>
                            </div>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="credit-reason">Reason</Label>
                            <Input
                                id="credit-reason"
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                                required
                                maxLength={2000}
                                aria-invalid={!!form.errors.reason}
                                placeholder="For example, a cancelled charge or fee correction"
                            />
                        </div>
                        <Collapsible>
                            <CollapsibleTrigger asChild>
                                <Button type="button" variant="outline">
                                    <ChevronDown className="size-4" />
                                    Review original charges
                                </Button>
                            </CollapsibleTrigger>
                            <CollapsibleContent className="pt-4">
                                <div className="flex flex-col gap-3">
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id="choose-credit-lines"
                                            checked={chooseLines}
                                            onCheckedChange={(checked) => {
                                                const choosing =
                                                    checked === true;
                                                setChooseLines(choosing);
                                                form.setData(
                                                    'source_invoice_line_ids',
                                                    choosing
                                                        ? source.lines
                                                              .filter(
                                                                  (line) =>
                                                                      line.remaining_net_centavos +
                                                                          line.remaining_tax_centavos >
                                                                      0,
                                                              )
                                                              .map(
                                                                  (line) =>
                                                                      line.id,
                                                              )
                                                        : [],
                                                );
                                            }}
                                        />
                                        <Label htmlFor="choose-credit-lines">
                                            Choose specific charges
                                        </Label>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Estimated proportional reduction of
                                        remaining original charges. The saved
                                        draft’s net and tax amounts are final.
                                    </p>
                                    {source.lines.map((line) => (
                                        <div
                                            key={line.id}
                                            className="flex items-center justify-between gap-4 border-b py-2 text-sm"
                                        >
                                            <div className="flex items-center gap-2">
                                                {chooseLines && (
                                                    <Checkbox
                                                        id={`credit-line-${line.id}`}
                                                        checked={form.data.source_invoice_line_ids.includes(
                                                            line.id,
                                                        )}
                                                        disabled={
                                                            line.remaining_net_centavos +
                                                                line.remaining_tax_centavos ===
                                                            0
                                                        }
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            form.setData(
                                                                'source_invoice_line_ids',
                                                                checked === true
                                                                    ? [
                                                                          ...form
                                                                              .data
                                                                              .source_invoice_line_ids,
                                                                          line.id,
                                                                      ]
                                                                    : form.data.source_invoice_line_ids.filter(
                                                                          (
                                                                              id,
                                                                          ) =>
                                                                              id !==
                                                                              line.id,
                                                                      ),
                                                            )
                                                        }
                                                    />
                                                )}
                                                <Label
                                                    htmlFor={
                                                        chooseLines
                                                            ? `credit-line-${line.id}`
                                                            : undefined
                                                    }
                                                >
                                                    {line.description}
                                                </Label>
                                            </div>
                                            <div className="text-right">
                                                <p>
                                                    Remaining{' '}
                                                    <Money
                                                        amount={
                                                            (line.remaining_net_centavos +
                                                                line.remaining_tax_centavos) /
                                                            100
                                                        }
                                                    />
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    Estimated credit{' '}
                                                    <Money
                                                        amount={
                                                            (preview.get(
                                                                line.id,
                                                            ) ?? 0) / 100
                                                        }
                                                    />
                                                </p>
                                            </div>
                                        </div>
                                    ))}
                                    {chooseLines &&
                                        selectedLines.length === 0 && (
                                            <InputError message="Select at least one charge." />
                                        )}
                                </div>
                            </CollapsibleContent>
                        </Collapsible>
                        {allErrors && (
                            <Alert>
                                <AlertDescription>{allErrors}</AlertDescription>
                            </Alert>
                        )}
                    </CardContent>
                </Card>
                <div className="flex justify-end gap-2">
                    {reissuing && credit && (
                        <Button asChild variant="outline">
                            <Link href={show(credit.id).url}>Cancel</Link>
                        </Button>
                    )}
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            !amountValid ||
                            !form.data.reason.trim() ||
                            !form.data.issue_date ||
                            (reissuing &&
                                (!form.data.reissue_reason.trim() ||
                                    !form.data.void_date ||
                                    form.data.issue_date < form.data.void_date))
                        }
                    >
                        {form.processing
                            ? 'Saving…'
                            : reissuing
                              ? 'Void & create replacement'
                              : credit
                                ? 'Save draft changes'
                                : 'Save draft'}
                    </Button>
                </div>
            </form>
        </RecordCurrency>
    );
}
