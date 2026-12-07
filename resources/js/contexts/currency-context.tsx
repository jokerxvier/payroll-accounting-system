import { createContext, useContext } from 'react';
import type { PropsWithChildren } from 'react';
import type { CurrencySettings } from '@/types/currency';

// Kept local to each React tree: tenant navigation and concurrent renders must
// never share mutable currency state. Standalone components retain PHP support.
const CurrencyContext = createContext<CurrencySettings>({
    code: 'PHP',
    display: 'symbol',
});

export function CurrencyProvider({
    value,
    children,
}: PropsWithChildren<{ value: CurrencySettings }>) {
    return (
        <CurrencyContext.Provider value={value}>
            {children}
        </CurrencyContext.Provider>
    );
}

export function useCurrency(): CurrencySettings {
    return useContext(CurrencyContext);
}

export function CurrencyCode() {
    return <>{useCurrency().code}</>;
}
