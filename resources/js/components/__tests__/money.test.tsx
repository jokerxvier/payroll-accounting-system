import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Money } from '@/components/money';
import { PageHeader } from '@/components/page-header';
import { RecordCurrency } from '@/components/record-currency';
import { CurrencyProvider } from '@/contexts/currency-context';
import { useMoneyFormatter } from '@/hooks/use-money-formatter';
import { formatMoney, formatMoneyCompact } from '@/lib/format-money';

function ChartAmounts() {
    const money = useMoneyFormatter();

    return (
        <p>
            {money.formatMoney(59000.5)} / {money.formatMoneyCompact(59000.5)}
        </p>
    );
}

describe('organisation currency', () => {
    it('updates rendered currency when switching tenants without leaking to another tree', () => {
        const { rerender } = render(
            <CurrencyProvider value={{ code: 'AED', display: 'code' }}>
                <Money amount={59000.5} />
            </CurrencyProvider>,
        );
        expect(screen.getByText(/AED\s59,000.50/)).toBeInTheDocument();
        rerender(
            <CurrencyProvider value={{ code: 'USD', display: 'code' }}>
                <Money amount={59000.5} />
            </CurrencyProvider>,
        );
        expect(screen.getByText(/USD\s59,000.50/)).toBeInTheDocument();
        expect(screen.queryByText(/AED/)).not.toBeInTheDocument();

        render(
            <CurrencyProvider value={{ code: 'PHP', display: 'code' }}>
                <div data-testid="other-tenant">
                    <Money amount={59000.5} />
                </div>
            </CurrencyProvider>,
        );
        expect(
            within(screen.getByTestId('other-tenant')).getByText(
                /PHP\s59,000.50/,
            ),
        ).toBeInTheDocument();
        expect(screen.getByText(/USD\s59,000.50/)).toBeInTheDocument();
    });

    it('uses saved record units and display ahead of current organisation settings', () => {
        render(
            <CurrencyProvider value={{ code: 'AED', display: 'hidden' }}>
                <RecordCurrency currency="PHP" display="code">
                    <Money amount={125.75} />
                </RecordCurrency>
                <Money amount={12.5} currency="USD" display="symbol" />
            </CurrencyProvider>,
        );
        expect(screen.getByText(/PHP\s125.75/)).toBeInTheDocument();
        expect(screen.getByText('$12.50')).toBeInTheDocument();
    });

    it('names the currency in the heading for amount-only views and preserves negative signs', () => {
        render(
            <CurrencyProvider value={{ code: 'AED', display: 'hidden' }}>
                <PageHeader title="Payroll" />
                <Money amount={-1234.5} signed />
            </CurrencyProvider>,
        );
        expect(screen.getByText('Amounts in AED')).toBeInTheDocument();
        expect(screen.getByText('−1,234.50')).toBeInTheDocument();
    });

    it('uses tenant settings for chart amounts and compact labels', () => {
        render(
            <CurrencyProvider value={{ code: 'AED', display: 'code' }}>
                <ChartAmounts />
            </CurrencyProvider>,
        );
        expect(
            screen.getByText(/AED\s59,000.50 \/ AED 59K/),
        ).toBeInTheDocument();
        expect(
            formatMoneyCompact(-1_250_000, {
                currency: 'USD',
                display: 'code',
            }),
        ).toBe('−USD 1.3M');
        expect(
            formatMoneyCompact(0, { currency: 'PHP', display: 'hidden' }),
        ).toBe('0');
        expect(
            formatMoney(59000.5, { currency: 'PHP', display: 'code' }),
        ).toMatch(/PHP\s59,000.50/);
    });
});
