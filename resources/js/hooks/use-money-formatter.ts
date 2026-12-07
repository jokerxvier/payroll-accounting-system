import { useCurrency } from '@/contexts/currency-context';
import { formatMoney, formatMoneyCompact } from '@/lib/format-money';
import type { MoneyFormatOptions } from '@/lib/format-money';

export function useMoneyFormatter() {
    const settings = useCurrency();
    const defaults = { currency: settings.code, display: settings.display };

    return {
        formatMoney: (amount: number, options: MoneyFormatOptions = {}) =>
            formatMoney(amount, { ...defaults, ...options }),
        formatMoneyCompact: (
            amount: number,
            options: MoneyFormatOptions = {},
        ) => formatMoneyCompact(amount, { ...defaults, ...options }),
    };
}
