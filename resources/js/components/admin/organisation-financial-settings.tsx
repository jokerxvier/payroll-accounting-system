import { CurrencySelect } from '@/components/currency-select';
import InputError from '@/components/input-error';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { DatePicker } from '@/components/ui/date-picker';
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
import { Switch } from '@/components/ui/switch';
import { formatMoney } from '@/lib/format-money';
import type { CurrencyCode, CurrencyDisplay } from '@/types/currency';

export interface ContributionSettings {
    rows: {
        code: string;
        label: string;
        enabled: boolean;
        employee_share_paid_by_employer: boolean;
        currency: string;
        currency_compatible: boolean;
    }[];
    today: string;
    effective_from: string | null;
    reason: string | null;
    upcoming_policies?: {
        id: number;
        effective_from: string;
        reason: string | null;
        disabled_codes: string[];
        employer_paid_codes: string[];
    }[];
}

export interface OrganisationFinancialData {
    base_currency: CurrencyCode;
    currency_display: CurrencyDisplay;
    disabled_contribution_codes: string[];
    employer_paid_contribution_codes: string[];
    contributions_effective_from: string;
    contributions_reason: string;
}

export function OrganisationFinancialSettings({
    data,
    errors,
    onChange,
    locked,
    contributions,
}: {
    data: OrganisationFinancialData;
    errors: Partial<Record<keyof OrganisationFinancialData, string>>;
    onChange: <K extends keyof OrganisationFinancialData>(
        key: K,
        value: OrganisationFinancialData[K],
    ) => void;
    locked: boolean;
    contributions: ContributionSettings;
}) {
    const toggleCode = (
        key: 'disabled_contribution_codes' | 'employer_paid_contribution_codes',
        code: string,
        included: boolean,
    ) => {
        onChange(
            key,
            included
                ? [...new Set([...data[key], code])]
                : data[key].filter((value) => value !== code),
        );
    };
    const incompatible = contributions.rows.filter(
        (row) =>
            !data.disabled_contribution_codes.includes(row.code) &&
            row.currency !== data.base_currency,
    );

    return (
        <>
            <Card>
                <CardHeader>
                    <CardTitle>Currency</CardTitle>
                    <CardDescription>
                        One currency for this organization’s payroll and
                        accounting. Amounts are never converted.
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="base_currency">
                            Organization currency
                        </Label>
                        <CurrencySelect
                            value={data.base_currency}
                            onChange={(value) =>
                                onChange('base_currency', value)
                            }
                            disabled={locked}
                            invalid={!!errors.base_currency}
                        />
                        <p className="text-xs text-muted-foreground">
                            {locked
                                ? 'Currency is locked because monetary data has been saved.'
                                : 'Choose before saving salaries, recurring templates, or financial documents. The first monetary data permanently locks this choice.'}
                        </p>
                        <InputError message={errors.base_currency} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="currency_display">
                            Currency display
                        </Label>
                        <Select
                            value={data.currency_display}
                            onValueChange={(value) =>
                                onChange(
                                    'currency_display',
                                    value as CurrencyDisplay,
                                )
                            }
                        >
                            <SelectTrigger
                                id="currency_display"
                                aria-invalid={!!errors.currency_display}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    <SelectItem value="code">
                                        Currency code (
                                        {formatMoney(59000.5, {
                                            currency: data.base_currency,
                                            display: 'code',
                                        })}
                                        )
                                    </SelectItem>
                                    <SelectItem value="symbol">
                                        Currency symbol (
                                        {formatMoney(59000.5, {
                                            currency: data.base_currency,
                                            display: 'symbol',
                                        })}
                                        )
                                    </SelectItem>
                                    <SelectItem value="hidden">
                                        Amount only (
                                        {formatMoney(59000.5, {
                                            currency: data.base_currency,
                                            display: 'hidden',
                                        })}
                                        )
                                    </SelectItem>
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-muted-foreground">
                            Amount-only views still name the currency in the
                            heading. Previously issued documents keep their
                            original appearance.
                        </p>
                        <InputError message={errors.currency_display} />
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Payroll deductions</CardTitle>
                    <CardDescription>
                        Apply these settings only to this organization. Changing
                        currency does not switch deductions on or off. Existing
                        employee exemptions continue to apply.
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4">
                    {incompatible.length > 0 && (
                        <div
                            role="alert"
                            className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                        >
                            Enabled tables use a different currency:{' '}
                            {incompatible
                                .map((row) => `${row.label} (${row.currency})`)
                                .join(', ')}
                            . Disable those deductions or use a compatible
                            currency before computing payroll. No exchange-rate
                            conversion is performed.
                        </div>
                    )}
                    {contributions.rows.map((row) => {
                        const enabled =
                            !data.disabled_contribution_codes.includes(
                                row.code,
                            );

                        return (
                            <div
                                key={row.code}
                                className="grid gap-3 rounded-md border p-4"
                            >
                                <div className="flex items-center justify-between gap-4">
                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor={`contribution-${row.code}`}
                                        >
                                            {row.label}
                                        </Label>
                                        <p className="text-xs text-muted-foreground">
                                            {row.code} · Table currency:{' '}
                                            {row.currency}
                                        </p>
                                    </div>
                                    <Switch
                                        id={`contribution-${row.code}`}
                                        checked={enabled}
                                        onCheckedChange={(checked) => {
                                            toggleCode(
                                                'disabled_contribution_codes',
                                                row.code,
                                                !checked,
                                            );

                                            if (!checked) {
                                                toggleCode(
                                                    'employer_paid_contribution_codes',
                                                    row.code,
                                                    false,
                                                );
                                            }
                                        }}
                                    />
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id={`employer-paid-${row.code}`}
                                        disabled={!enabled}
                                        checked={
                                            enabled &&
                                            data.employer_paid_contribution_codes.includes(
                                                row.code,
                                            )
                                        }
                                        onCheckedChange={(checked) =>
                                            toggleCode(
                                                'employer_paid_contribution_codes',
                                                row.code,
                                                checked === true,
                                            )
                                        }
                                    />
                                    <Label
                                        htmlFor={`employer-paid-${row.code}`}
                                        className="text-sm font-normal"
                                    >
                                        Employer pays the employee share of{' '}
                                        {row.label}
                                    </Label>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {enabled
                                        ? 'When the employer pays the employee share, the contribution remains due and is recorded as employer cost.'
                                        : 'Disabled: neither employee nor employer contributions are calculated for this code.'}
                                </p>
                            </div>
                        );
                    })}
                    <InputError message={errors.disabled_contribution_codes} />
                    <InputError
                        message={errors.employer_paid_contribution_codes}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="contributions_effective_from">
                                Changes effective from
                            </Label>
                            <DatePicker
                                id="contributions_effective_from"
                                value={data.contributions_effective_from}
                                onChange={(value) =>
                                    onChange(
                                        'contributions_effective_from',
                                        value,
                                    )
                                }
                                ariaInvalid={
                                    !!errors.contributions_effective_from
                                }
                            />
                            <InputError
                                message={errors.contributions_effective_from}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="contributions_reason">
                                Reason for deduction changes
                            </Label>
                            <Input
                                id="contributions_reason"
                                value={data.contributions_reason}
                                onChange={(event) =>
                                    onChange(
                                        'contributions_reason',
                                        event.target.value,
                                    )
                                }
                                maxLength={1000}
                                aria-invalid={!!errors.contributions_reason}
                            />
                            <InputError message={errors.contributions_reason} />
                        </div>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        A date and reason are required when changing deductions.
                        Recompute affected draft or computed payroll before
                        approval. Finalized payroll retains its saved
                        calculations.
                    </p>
                    {contributions.effective_from && (
                        <p className="text-xs text-muted-foreground">
                            Current policy effective from{' '}
                            {contributions.effective_from}
                            {contributions.reason
                                ? `: ${contributions.reason}`
                                : ''}
                        </p>
                    )}
                    {!!contributions.upcoming_policies?.length && (
                        <section
                            aria-labelledby="scheduled-policies"
                            className="grid gap-3 rounded-md border p-4"
                        >
                            <h3
                                id="scheduled-policies"
                                className="text-sm font-medium"
                            >
                                Scheduled deduction changes
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                The switches above show the policy active today.
                                These saved changes take effect for payroll
                                periods ending on or after their effective date.
                            </p>
                            <ul className="grid gap-3">
                                {contributions.upcoming_policies.map(
                                    (policy) => (
                                        <li
                                            key={policy.id}
                                            className="grid gap-1 text-sm"
                                        >
                                            <p className="font-medium">
                                                Effective{' '}
                                                {policy.effective_from}
                                            </p>
                                            {policy.reason && (
                                                <p>{policy.reason}</p>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                Disabled deductions:{' '}
                                                {policy.disabled_codes.join(
                                                    ', ',
                                                ) || 'None'}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Employer-paid employee shares:{' '}
                                                {policy.employer_paid_codes.join(
                                                    ', ',
                                                ) || 'None'}
                                            </p>
                                        </li>
                                    ),
                                )}
                            </ul>
                        </section>
                    )}
                </CardContent>
            </Card>
        </>
    );
}
