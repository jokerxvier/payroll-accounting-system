import type { CurrencyDisplay } from '@/types/currency';

export interface MoneyFormatOptions {
    showSymbol?: boolean;
    currency?: string;
    display?: CurrencyDisplay;
}

/** Amounts use major units; callers convert integer minor units once. */
export function formatMoney(
    amount: number,
    options: MoneyFormatOptions = {},
): string {
    const { currency = 'PHP', display = 'symbol', showSymbol } = options;
    const hidden = showSymbol === false || display === 'hidden';

    return new Intl.NumberFormat('en-PH', {
        style: hidden ? 'decimal' : 'currency',
        currency,
        currencyDisplay: display === 'code' ? 'code' : 'symbol',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Math.abs(amount));
}

/** Compact chart labels use the same currency settings as full amounts. */
export function formatMoneyCompact(
    amount: number,
    options: MoneyFormatOptions = {},
): string {
    const magnitude = Math.abs(amount);
    const sign = amount < 0 ? '−' : '';
    const abbreviated =
        magnitude >= 1_000_000
            ? `${trimZero(magnitude / 1_000_000)}M`
            : magnitude >= 1_000
              ? `${trimZero(magnitude / 1_000)}K`
              : String(Math.round(magnitude));
    const { currency = 'PHP', display = 'symbol', showSymbol } = options;

    if (showSymbol === false || display === 'hidden') {
        return `${sign}${abbreviated}`;
    }

    const parts = new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency,
        currencyDisplay: display === 'code' ? 'code' : 'symbol',
        maximumFractionDigits: 0,
    }).formatToParts(0);
    const prefix =
        parts.find((part) => part.type === 'currency')?.value ?? currency;
    const separator = /^[A-Z]/.test(prefix) ? ' ' : '';

    return `${sign}${prefix}${separator}${abbreviated}`;
}

function trimZero(value: number): string {
    const oneDecimal = value.toFixed(1);

    return oneDecimal.endsWith('.0') ? oneDecimal.slice(0, -2) : oneDecimal;
}
