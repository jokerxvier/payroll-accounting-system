import { usePage } from '@inertiajs/react';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { CurrencyCode } from '@/types/currency';

export function CurrencySelect({
    id = 'base_currency',
    value,
    onChange,
    disabled = false,
    invalid = false,
}: {
    id?: string;
    value: CurrencyCode;
    onChange: (value: CurrencyCode) => void;
    disabled?: boolean;
    invalid?: boolean;
}) {
    const { currencyOptions = [] } = usePage().props;
    const options = currencyOptions.filter(
        (option) => option.is_enabled || option.code === value,
    );
    const current = currencyOptions.find((option) => option.code === value);

    return (
        <Select
            value={value}
            onValueChange={onChange}
            disabled={disabled || (options.length === 0 && !value)}
        >
            <SelectTrigger id={id} aria-invalid={invalid}>
                <SelectValue
                    placeholder={
                        options.length
                            ? 'Choose a currency'
                            : 'No enabled currencies'
                    }
                />
            </SelectTrigger>
            <SelectContent>
                <SelectGroup>
                    {value && !current && (
                        <SelectItem value={value} disabled>
                            {value} (current)
                        </SelectItem>
                    )}
                    {options.map((option) => (
                        <SelectItem
                            key={option.code}
                            value={option.code}
                            disabled={!option.is_enabled}
                        >
                            {option.code} — {option.name}
                            {!option.is_enabled && ' (disabled · current)'}
                        </SelectItem>
                    ))}
                </SelectGroup>
            </SelectContent>
        </Select>
    );
}
