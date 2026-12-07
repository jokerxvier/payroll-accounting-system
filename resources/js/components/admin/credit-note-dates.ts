import type { CreditNoteDetail } from '@/types/credit-note';

/** Server-provided YYYY-MM-DD dates compare directly without timezone conversion. */
export function latestCreditDate(
    ...dates: (string | null | undefined)[]
): string {
    return dates.reduce<string>(
        (latest, date) => (date && date > latest ? date : latest),
        '',
    );
}

export function creditNoteActivityDate(credit: CreditNoteDetail): string {
    return latestCreditDate(
        credit.issue_date,
        ...credit.allocations.flatMap((allocation) => [
            allocation.allocation_date,
            allocation.reversal_date,
        ]),
    );
}
