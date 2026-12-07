<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteLine;
use App\Models\Pas\Invoice;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CreditNoteCalculator
{
    public function __construct(private readonly CreditNoteEligibility $eligibility) {}

    /** @return list<array<string, mixed>> */
    public function remainingLines(Invoice $source, ?int $excludedCreditNoteId = null): array
    {
        $evidence = $this->eligibility->assertSource($source);
        $lock = DB::transactionLevel() > 0;
        $approvedIds = CreditNote::query()->where('source_invoice_id', $source->id)
            ->where('status', CreditNote::STATUS_APPROVED)
            ->when($excludedCreditNoteId !== null, fn ($query) => $query->where('id', '!=', $excludedCreditNoteId))
            ->when($lock, fn ($query) => $query->lockForUpdate())->pluck('id');
        $used = CreditNoteLine::query()->whereIn('credit_note_id', $approvedIds)
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->groupBy('source_invoice_line_id');
        $result = [];
        foreach ($source->lines()->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get() as $line) {
            $credited = $used->get($line->id);
            $net = $line->line_net_centavos - (int) ($credited?->sum('net_centavos') ?? 0);
            $tax = $line->line_tax_centavos - (int) ($credited?->sum('tax_centavos') ?? 0);
            if ($net < min(0, $line->line_net_centavos) || $net > max(0, $line->line_net_centavos) || $tax < min(0, $line->line_tax_centavos) || $tax > max(0, $line->line_tax_centavos)) {
                throw new DomainException('Existing credits exceed original line amounts. Reconcile the source before proceeding.');
            }
            $result[] = [
                'source_invoice_line_id' => $line->id,
                'description' => $line->description,
                'account_id' => $line->account_id,
                'tax_account_id' => $evidence['tax_account_id'],
                'net_centavos' => $net,
                'tax_centavos' => $tax,
                'total_centavos' => $net + $tax,
                'snapshot' => ['invoice_number' => $source->number, 'journal_entry_id' => $source->journal_entry_id, 'original_net_centavos' => $line->line_net_centavos, 'original_tax_centavos' => $line->line_tax_centavos, 'tax_rate_id' => $line->tax_rate_id, 'is_vat_inclusive' => $source->is_vat_inclusive],
            ];
        }

        return $result;
    }

    /**
     * Original net and tax components are proportioned with half-even rounding.
     * Any residual cent is assigned by greatest signed rounding remainder, then
     * original line order, without crossing a component's original-value cap.
     *
     * @param  list<int>  $selectedIds
     * @return list<array<string, mixed>>
     */
    public function calculate(Invoice $source, int $amount, array $selectedIds = []): array
    {
        $remaining = $this->remainingLines($source);
        $allIds = array_column($remaining, 'source_invoice_line_id');
        if (array_diff($selectedIds, $allIds) !== []) {
            throw new DomainException('Selected charges must belong to the original invoice.');
        }
        $hasDiscount = collect($remaining)->contains(fn (array $line): bool => $line['net_centavos'] < 0 || $line['tax_centavos'] < 0);
        if ($hasDiscount && $selectedIds !== [] && count(array_unique($selectedIds)) !== count($allIds)) {
            throw new DomainException('Invoices with discounts require a proportional reduction of all original charges.');
        }
        $allRemaining = array_sum(array_column($remaining, 'total_centavos'));
        $lines = array_values(array_filter($remaining, fn (array $line): bool => $selectedIds === [] || in_array($line['source_invoice_line_id'], $selectedIds, true)));
        $denominator = array_sum(array_column($lines, 'total_centavos'));
        if ($amount <= 0 || $amount > $denominator || $amount > $allRemaining) {
            throw new DomainException('The credit must be positive and cannot exceed the remaining original charges.');
        }
        $components = [];
        foreach ($lines as $index => $line) {
            foreach (['net_centavos', 'tax_centavos'] as $field) {
                $weight = (int) $line[$field];
                $product = bcmul((string) $amount, (string) $weight, 0);
                $value = (int) bcdiv($product, (string) $denominator, 0);
                $remainder = bcmod($product, (string) $denominator);
                $comparison = bccomp(bcmul(ltrim($remainder, '-'), '2', 0), (string) $denominator);
                if ($comparison > 0 || ($comparison === 0 && abs($value) % 2 === 1)) {
                    $value += $weight < 0 ? -1 : 1;
                }
                $components[] = ['index' => $index, 'field' => $field, 'weight' => $weight, 'value' => $value, 'remainder' => bcsub($product, bcmul((string) $value, (string) $denominator, 0), 0)];
            }
        }
        $difference = $amount - array_sum(array_column($components, 'value'));
        $direction = $difference <=> 0;
        $order = array_keys($components);
        usort($order, fn (int $a, int $b): int => $direction * bccomp($components[$b]['remainder'], $components[$a]['remainder']) ?: $a <=> $b);
        foreach ($order as $index) {
            if ($difference === 0) {
                break;
            }
            $component = $components[$index];
            $candidate = $component['value'] + $direction;
            if ($candidate >= min(0, $component['weight']) && $candidate <= max(0, $component['weight'])) {
                $component['value'] = $candidate;
                $components[$index] = $component;
                $difference -= $direction;
            }
        }
        if ($difference !== 0) {
            throw new DomainException('The requested credit cannot be rounded within the original component limits.');
        }
        foreach ($components as $component) {
            $lines[$component['index']][$component['field']] = $component['value'];
        }
        foreach ($lines as &$line) {
            $line['total_centavos'] = $line['net_centavos'] + $line['tax_centavos'];
        }
        unset($line);

        return $lines;
    }
}
