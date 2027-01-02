import { describe, expect, it } from 'vitest';
import { calculateInvoiceTotals, divideHalfEven } from '@/lib/invoice-totals';
import type { InvoiceTaxRateOption, TaxMode } from '@/types';

const rates = new Map<number, InvoiceTaxRateOption>([
    [
        1,
        {
            id: 1,
            code: 'VAT_5',
            name: 'VAT 5%',
            type: 'vat_sales',
            rate_bps: 500,
        } as InvoiceTaxRateOption,
    ],
]);

function price(centavos: number, taxMode: TaxMode, quantity = '1') {
    return calculateInvoiceTotals(
        [{ quantity, unit_price_centavos: centavos, tax_rate_id: 1 }],
        taxMode,
        rates,
    );
}

describe('calculateInvoiceTotals', () => {
    it.each([
        ['exclusive', 89_950, 4_498, 94_448],
        ['inclusive', 85_667, 4_283, 89_950],
        ['none', 89_950, 0, 89_950],
    ] as const)('prices 899.50 as %s', (mode, subtotal, vat, total) => {
        expect(price(89_950, mode)).toMatchObject({
            subtotal,
            vat,
            total,
            lines: [{ net: subtotal, tax: vat }],
        });
    });

    it('rounds an exact half to the even centavo, as the server does', () => {
        // 0.50 at 5% is 2.5 centavos: 2, where Math.round would say 3.
        expect(price(50, 'exclusive').vat).toBe(2);
        expect(price(70, 'exclusive').vat).toBe(4);
        expect(price(50, 'exclusive', '-1').vat).toBe(-2);
        expect(divideHalfEven(-7n, 2n)).toBe(-4n);
    });

    it('stays exact where a float would not', () => {
        expect(price(900_719_925_474, 'none', '3.3333').total).toBe(
            3_002_369_727_582,
        );
    });

    it.each(['', '-', '.', 'abc'])('counts quantity %j as nothing', (typed) => {
        expect(price(10_000, 'exclusive', typed).total).toBe(0);
    });
});
