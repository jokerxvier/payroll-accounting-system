import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { TAX_MODE_LABELS } from '@/types';
import type { TaxMode } from '@/types';

const DESCRIPTIONS: Record<TaxMode, string> = {
    exclusive: 'Tax is added on top of the prices you enter.',
    inclusive: 'The prices you enter already contain the tax.',
    none: 'Outside VAT. No tax is charged and it is not a VAT-exempt sale.',
};

/** How the prices on a document relate to tax. Sits directly above its lines. */
export function TaxModeSelect({
    value,
    onChange,
    error,
}: {
    value: TaxMode;
    onChange: (value: TaxMode) => void;
    error?: string;
}) {
    return (
        <div className="space-y-2">
            <Label htmlFor="tax_mode">Tax</Label>
            <Select
                value={value}
                onValueChange={(next) => onChange(next as TaxMode)}
            >
                <SelectTrigger
                    id="tax_mode"
                    className="w-full sm:w-56"
                    aria-describedby="tax_mode_description"
                    aria-invalid={!!error}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {Object.entries(TAX_MODE_LABELS).map(([mode, label]) => (
                        <SelectItem key={mode} value={mode}>
                            {label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <p
                id="tax_mode_description"
                className="text-xs text-muted-foreground"
            >
                {DESCRIPTIONS[value]}
            </p>
            <InputError message={error} />
        </div>
    );
}
