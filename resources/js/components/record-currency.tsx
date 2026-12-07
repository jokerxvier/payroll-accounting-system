import type { PropsWithChildren } from 'react';
import { CurrencyProvider, useCurrency } from '@/contexts/currency-context';
import type { CurrencyCode, CurrencyDisplay } from '@/types/currency';

/** Saved document units take precedence over the currently selected tenant. */
export function RecordCurrency({
    currency = 'PHP',
    display,
    children,
}: PropsWithChildren<{ currency?: CurrencyCode; display?: CurrencyDisplay }>) {
    const current = useCurrency();

    return (
        <CurrencyProvider
            value={{ code: currency, display: display ?? current.display }}
        >
            {children}
        </CurrencyProvider>
    );
}
