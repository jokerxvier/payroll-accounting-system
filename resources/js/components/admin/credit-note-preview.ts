import type { CreditSourceLine } from '@/types/credit-note';

/** Gross-only estimate. Saved server-calculated net/tax lines are authoritative. */
export function creditNotePreview(
    amount: number,
    lines: CreditSourceLine[],
): Map<number, number> {
    const eligible = lines.filter(
        (line) => line.remaining_net_centavos + line.remaining_tax_centavos > 0,
    );
    const total = eligible.reduce(
        (sum, line) =>
            sum +
            BigInt(line.remaining_net_centavos) +
            BigInt(line.remaining_tax_centavos),
        0n,
    );

    if (
        !Number.isSafeInteger(amount) ||
        amount <= 0 ||
        total === 0n ||
        BigInt(amount) > total
    ) {
        return new Map();
    }

    const weighted = eligible.map((line) => {
        const product =
            BigInt(amount) *
            (BigInt(line.remaining_net_centavos) +
                BigInt(line.remaining_tax_centavos));

        return {
            id: line.id,
            amount: Number(product / total),
            remainder: product % total,
        };
    });
    const remainder =
        amount - weighted.reduce((sum, line) => sum + line.amount, 0);
    const ranked = [...weighted].sort((a, b) =>
        a.remainder === b.remainder
            ? a.id - b.id
            : a.remainder > b.remainder
              ? -1
              : 1,
    );

    for (let index = 0; index < remainder; index++) {
        ranked[index].amount += 1;
    }

    return new Map(weighted.map((line) => [line.id, line.amount]));
}
