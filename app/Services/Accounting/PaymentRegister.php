<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\Payment;
use App\Support\DayBoundary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The receipts and payments-out registers: one query behind the screen, its
 * totals, and every export.
 *
 * Totals are kept per status and never added together. A draft has moved no
 * money and a voided payment has been reversed, so one figure across all
 * three would describe nothing that happened.
 *
 * @phpstan-type RegisterTotal array{status: string, count: int, amount_centavos: int, unapplied_centavos: int}
 */
final class PaymentRegister
{
    /** @return Builder<Payment> */
    public function query(PaymentRegisterFilters $filters): Builder
    {
        // Bounds are inclusive at both ends, and go through DayBoundary
        // rather than a bare 'Y-m-d': a `date` column compared to a plain
        // date string drops the last day of the range under SQLite.
        $after = $filters->from !== null ? DayBoundary::start($filters->from) : null;
        $before = $filters->to !== null ? DayBoundary::end($filters->to) : null;

        return Payment::query()
            ->ofType($filters->type)
            ->when($filters->status !== null, fn (Builder $query) => $query->where('status', $filters->status))
            ->matching($filters->search)
            ->when($after !== null, fn (Builder $query) => $query->where('payment_date', '>=', $after))
            ->when($before !== null, fn (Builder $query) => $query->where('payment_date', '<=', $before));
    }

    /**
     * The register's rows in reading order, with what each one prints.
     *
     * `journalEntry` joins the list to the books: a posted payment shows the
     * entry it wrote, so somebody reconciling can get from the receipt to the
     * ledger without opening the payment first.
     *
     * @return Builder<Payment>
     */
    public function rows(PaymentRegisterFilters $filters): Builder
    {
        return $this->query($filters)
            ->with([
                'contact:id,name',
                'cashAccount:id,code,name',
                'journalEntry:id,entry_number,status',
            ])
            ->orderByDesc('payment_date')
            ->orderByDesc('id');
    }

    /**
     * Totals for the whole filtered set, one row per status that has any.
     *
     * @return list<RegisterTotal>
     */
    public function totals(PaymentRegisterFilters $filters): array
    {
        $rows = $this->query($filters)
            ->toBase()
            ->select('status')
            ->selectRaw('COUNT(*) as payment_count')
            ->selectRaw('SUM(amount_centavos) as amount_total')
            ->selectRaw('SUM(allocated_centavos) as allocated_total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $totals = [];

        foreach ([Payment::STATUS_POSTED, Payment::STATUS_DRAFT, Payment::STATUS_VOIDED] as $status) {
            $row = $rows->get($status);

            if ($row === null) {
                continue;
            }

            $totals[] = [
                'status' => $status,
                'count' => (int) $row->payment_count,
                'amount_centavos' => (int) $row->amount_total,
                'unapplied_centavos' => (int) $row->amount_total - (int) $row->allocated_total,
            ];
        }

        return $totals;
    }

    /**
     * Everything an export prints.
     *
     * Read in one transaction so a payment posted midway cannot leave a file
     * whose rows do not add up to its own totals.
     *
     * @return array{payments: Collection<int, Payment>, totals: list<RegisterTotal>}
     */
    public function export(PaymentRegisterFilters $filters): array
    {
        return DB::transaction(fn (): array => [
            'payments' => $this->rows($filters)->get(),
            'totals' => $this->totals($filters),
        ]);
    }

    /** What the register calls a payment: its reference, or its number. */
    public static function reference(Payment $payment): string
    {
        return $payment->reference ?? '#'.$payment->id;
    }

    public static function methodLabel(Payment $payment): string
    {
        return ucfirst(str_replace('_', ' ', $payment->method));
    }
}
