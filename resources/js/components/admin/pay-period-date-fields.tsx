import InputError from '@/components/input-error';
import { DatePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import type { PayPeriodSummary } from '@/types/payroll-run';

export interface PayPeriodDates {
    start_date: string;
    end_date: string;
    cutoff_date: string;
}

export function PayPeriodDateFields({
    values,
    errors,
    onChange,
    frequency,
    disabled = false,
}: {
    values: PayPeriodDates;
    errors: Partial<Record<keyof PayPeriodDates, string>>;
    onChange: (field: keyof PayPeriodDates, value: string) => void;
    frequency: PayPeriodSummary['frequency'];
    disabled?: boolean;
}) {
    return (
        <div className="flex flex-col gap-4">
            <p className="text-sm text-muted-foreground">
                {frequency === 'monthly'
                    ? 'Monthly periods run from the first through the last day of one calendar month.'
                    : 'Semi-monthly periods run from the 1st through the 15th, or the 16th through the last day of one calendar month.'}{' '}
                Periods cannot overlap other monthly or semi-monthly periods in
                this organisation.
            </p>
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="start_date">Earning-period start</Label>
                    <DatePicker
                        id="start_date"
                        value={values.start_date}
                        onChange={(value) => onChange('start_date', value)}
                        disabled={disabled}
                        ariaInvalid={!!errors.start_date}
                    />
                    <InputError message={errors.start_date} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="end_date">Earning-period end</Label>
                    <DatePicker
                        id="end_date"
                        value={values.end_date}
                        onChange={(value) => onChange('end_date', value)}
                        disabled={disabled}
                        ariaInvalid={!!errors.end_date}
                    />
                    <InputError message={errors.end_date} />
                </div>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="cutoff_date">Approval cutoff (optional)</Label>
                <DatePicker
                    id="cutoff_date"
                    value={values.cutoff_date}
                    onChange={(value) => onChange('cutoff_date', value)}
                    disabled={disabled}
                    ariaInvalid={!!errors.cutoff_date}
                />
                <p className="text-xs text-muted-foreground">
                    An informational approval deadline on or after the
                    earning-period end. It does not block approval
                    automatically.
                </p>
                <InputError message={errors.cutoff_date} />
            </div>
        </div>
    );
}
