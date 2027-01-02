import type { InvoiceTaxRateOption, TaxMode } from '@/types';

/**
 * The document's arithmetic, matching `InvoiceTotalsCalculator` to the centavo.
 *
 * Integers all the way, in BigInt, for two reasons. The server rounds an exact
 * half to the even centavo and `Math.round` rounds it up, so a preview built
 * on floats can disagree with the invoice it is previewing. And a large price
 * times a four-place quantity runs past what a JavaScript number holds exactly.
 */

interface PricedLine {
    quantity: string;
    unit_price_centavos: number;
    tax_rate_id: number | null;
}

export interface InvoicePreviewTotals {
    lines: Array<{ net: number; tax: number }>;
    vatable: number;
    exempt: number;
    zeroRated: number;
    subtotal: number;
    vat: number;
    total: number;
}

const QUANTITY_SCALE = 10_000n;
const BPS_DENOMINATOR = 10_000n;

function absolute(value: bigint): bigint {
    return value < 0n ? -value : value;
}

/** Mirrors `Money::dividedBy()`. The divisor is always positive here. */
export function divideHalfEven(value: bigint, divisor: bigint): bigint {
    const quotient = value / divisor;
    const twiceRemainder = absolute(value % divisor) * 2n;

    if (
        twiceRemainder < divisor ||
        (twiceRemainder === divisor && quotient % 2n === 0n)
    ) {
        return quotient;
    }

    return quotient + (value < 0n ? -1n : 1n);
}

/** A half-typed quantity ("", "-", ".") counts as nothing rather than NaN. */
function quantityInTenThousandths(quantity: string): bigint {
    const match = /^(-?)(\d*)\.?(\d{0,4})$/.exec(quantity.trim());

    if (match === null) {
        return 0n;
    }

    const [, sign, whole, fraction] = match;
    const units =
        BigInt(whole || '0') * QUANTITY_SCALE + BigInt(fraction.padEnd(4, '0'));

    return sign === '-' ? -units : units;
}

export function calculateInvoiceTotals(
    lines: PricedLine[],
    taxMode: TaxMode,
    rateById: ReadonlyMap<number, InvoiceTaxRateOption>,
): InvoicePreviewTotals {
    let vatable = 0;
    let exempt = 0;
    let zeroRated = 0;
    let vat = 0;

    const figures = lines.map((line) => {
        // Outside VAT, a rate left on a line charges nothing.
        const rate =
            taxMode === 'none' || line.tax_rate_id === null
                ? undefined
                : rateById.get(line.tax_rate_id);
        const extended = divideHalfEven(
            BigInt(line.unit_price_centavos) *
                quantityInTenThousandths(line.quantity),
            QUANTITY_SCALE,
        );

        let net = extended;
        let tax = 0n;

        if (
            rate !== undefined &&
            rate.rate_bps > 0 &&
            (rate.type === 'vat_sales' || rate.type === 'vat_purchase')
        ) {
            const bps = BigInt(rate.rate_bps);

            if (taxMode === 'inclusive') {
                tax = divideHalfEven(extended * bps, BPS_DENOMINATOR + bps);
                net = extended - tax;
            } else {
                tax = divideHalfEven(extended * bps, BPS_DENOMINATOR);
            }
        }

        const figure = { net: Number(net), tax: Number(tax) };

        // A line with no rate is exempt; a VAT rate at 0% stays VATable, so a
        // misconfigured rate shows up instead of hiding as zero-rated.
        if (rate === undefined || rate.type === 'exempt') {
            exempt += figure.net;
        } else if (rate.type === 'zero_rated') {
            zeroRated += figure.net;
        } else {
            vatable += figure.net;
        }

        vat += figure.tax;

        return figure;
    });

    const subtotal = vatable + exempt + zeroRated;

    return {
        lines: figures,
        vatable,
        exempt,
        zeroRated,
        subtotal,
        vat,
        total: subtotal + vat,
    };
}
