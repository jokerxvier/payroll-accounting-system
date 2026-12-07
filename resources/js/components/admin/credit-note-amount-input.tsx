import { Input } from '@/components/ui/input';
import { formatAmountInput, isAmountInput } from '@/lib/money-input';

export function CreditNoteAmountInput({
    id,
    value,
    onChange,
    disabled,
    invalid,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
    invalid?: boolean;
}) {
    return (
        <Input
            id={id}
            inputMode="decimal"
            value={value}
            disabled={disabled}
            aria-invalid={invalid}
            onChange={(event) => {
                if (isAmountInput(event.target.value)) {
                    onChange(event.target.value);
                }
            }}
            onBlur={() => onChange(formatAmountInput(value))}
            className="text-right tabular-nums"
            placeholder="0.00"
        />
    );
}
