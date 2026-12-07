import { usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { CurrencyProvider } from '@/contexts/currency-context';

export default function CurrencyLayout({ children }: PropsWithChildren) {
    const { currency } = usePage().props;

    return (
        <CurrencyProvider value={currency ?? { code: 'PHP', display: 'code' }}>
            {children}
        </CurrencyProvider>
    );
}
