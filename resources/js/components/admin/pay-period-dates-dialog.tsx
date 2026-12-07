import { Link, useForm } from '@inertiajs/react';
import { CalendarDays, Loader2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { PayPeriodDateFields } from '@/components/admin/pay-period-date-fields';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { updateDates } from '@/routes/admin/pay-periods';
import { show as payrollRunShow } from '@/routes/admin/payroll-runs';
import { PAYROLL_RUN_STATUS_LABELS } from '@/types/payroll-run';
import type { PayPeriodRow } from '@/types/payroll-run';

export function PayPeriodDatesDialog({
    period,
    onClose,
}: {
    period: PayPeriodRow;
    onClose: () => void;
}) {
    const form = useForm({
        start_date: period.start_date,
        end_date: period.end_date,
        cutoff_date: period.cutoff_date ?? '',
        reason: '',
        revision: period.revision,
    });
    const editable =
        period.date_edit.allowed && period.date_edit.blocking_runs.length === 0;
    const changed =
        form.data.start_date !== period.start_date ||
        form.data.end_date !== period.end_date ||
        form.data.cutoff_date !== (period.cutoff_date ?? '');
    const canSave =
        editable &&
        changed &&
        form.data.start_date !== '' &&
        form.data.end_date !== '' &&
        form.data.reason.trim() !== '' &&
        !form.processing;
    const generalError = Object.entries(form.errors)
        .filter(
            ([field]) =>
                ![
                    'start_date',
                    'end_date',
                    'cutoff_date',
                    'reason',
                    'revision',
                ].includes(field),
        )
        .map(([, message]) => message)
        .join(' ');

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!canSave) {
            return;
        }

        form.patch(updateDates(period.id).url, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) {
                    onClose();
                }
            }}
        >
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="flex flex-col gap-5">
                    <DialogHeader>
                        <DialogTitle>
                            {editable
                                ? 'Edit payroll period dates'
                                : 'Payroll period dates are locked'}
                        </DialogTitle>
                        <DialogDescription>
                            {period.code} ·{' '}
                            {period.frequency === 'monthly'
                                ? 'Monthly'
                                : 'Semi-monthly'}
                            . The period code and frequency stay unchanged.
                        </DialogDescription>
                    </DialogHeader>
                    {!editable && (
                        <Alert>
                            <CalendarDays />
                            <AlertTitle>Dates cannot be changed</AlertTitle>
                            <AlertDescription>
                                <p>
                                    {period.date_edit.blocked_reason ??
                                        'Every run sharing this period must be draft or computed before dates can be edited.'}
                                </p>
                                {period.date_edit.blocking_runs.length > 0 && (
                                    <ul className="list-disc pl-4">
                                        {period.date_edit.blocking_runs.map(
                                            (run) => (
                                                <li key={run.id}>
                                                    <Link
                                                        href={
                                                            payrollRunShow(
                                                                run.id,
                                                            ).url
                                                        }
                                                        className="underline underline-offset-4"
                                                    >
                                                        Run #{run.id}
                                                    </Link>
                                                    :{' '}
                                                    {
                                                        PAYROLL_RUN_STATUS_LABELS[
                                                            run.status
                                                        ]
                                                    }
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                )}
                            </AlertDescription>
                        </Alert>
                    )}
                    <PayPeriodDateFields
                        values={form.data}
                        errors={form.errors}
                        onChange={(field, value) => form.setData(field, value)}
                        frequency={period.frequency}
                        disabled={!editable || form.processing}
                    />
                    <section
                        aria-labelledby="affected-runs"
                        className="flex flex-col gap-2 rounded-md border p-3"
                    >
                        <h3 id="affected-runs" className="text-sm font-medium">
                            Affected payroll runs (
                            {period.date_edit.affected_runs.length})
                        </h3>
                        {period.date_edit.affected_runs.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No payroll runs have been generated for this
                                period.
                            </p>
                        ) : (
                            <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                {period.date_edit.affected_runs.map((run) => (
                                    <li key={run.id}>
                                        <Link
                                            href={payrollRunShow(run.id).url}
                                            className="underline underline-offset-4"
                                        >
                                            Run #{run.id}
                                        </Link>{' '}
                                        ·{' '}
                                        {PAYROLL_RUN_STATUS_LABELS[run.status]}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="text-sm text-muted-foreground">
                            Saving queues recalculation of every affected draft
                            or computed run using current active employees,
                            salaries, allowances, deductions and rules for the
                            revised period. Amounts may change. Previous results
                            cannot be approved, posted or downloaded while
                            recalculation is required.
                        </p>
                    </section>
                    <div className="grid gap-2">
                        <Label htmlFor="date-change-reason">
                            Reason for changing dates
                        </Label>
                        <Input
                            id="date-change-reason"
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            disabled={!editable || form.processing}
                            required
                            maxLength={2000}
                            aria-invalid={!!form.errors.reason}
                        />
                        <InputError message={form.errors.reason} />
                    </div>
                    <InputError message={form.errors.revision} />
                    <InputError role="alert" message={generalError} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={form.processing}
                        >
                            {editable ? 'Cancel' : 'Close'}
                        </Button>
                        {editable && (
                            <Button type="submit" disabled={!canSave}>
                                {form.processing && (
                                    <Loader2 className="size-4 animate-spin" />
                                )}
                                Save and recalculate
                            </Button>
                        )}
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
