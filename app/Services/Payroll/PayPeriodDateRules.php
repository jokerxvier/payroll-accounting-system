<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\Pas\PayPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PayPeriodDateRules
{
    /** @return array<string, list<mixed>> */
    public static function dates(): array
    {
        return [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'cutoff_date' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:end_date'],
        ];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function validate(array $data, int $schoolId, ?PayPeriod $existing = null): array
    {
        $rules = self::dates();
        if ($existing === null) {
            $rules += [
                'code' => ['required', 'string', 'max:32', Rule::unique('pas_pay_periods', 'code')->where('school_id', $schoolId)],
                'frequency' => ['required', Rule::in(PayPeriod::FREQUENCIES)],
                'status' => ['required', Rule::in(PayPeriod::STATUSES)],
            ];
        }
        $validated = Validator::make($data, $rules)->validate();
        $changed = $existing === null
            || $validated['start_date'] !== $existing->start_date->toDateString()
            || $validated['end_date'] !== $existing->end_date->toDateString();
        if (! $changed) {
            return $validated;
        }

        $start = CarbonImmutable::parse($validated['start_date']);
        $end = CarbonImmutable::parse($validated['end_date']);
        $frequency = $existing === null ? $validated['frequency'] : $existing->frequency;
        $sameMonth = $start->format('Y-m') === $end->format('Y-m');
        $valid = $frequency === PayPeriod::FREQUENCY_MONTHLY
            ? $sameMonth && $start->day === 1 && $end->isLastOfMonth()
            : $sameMonth && (($start->day === 1 && $end->day === 15) || ($start->day === 16 && $end->isLastOfMonth()));
        if (! $valid) {
            throw ValidationException::withMessages(['end_date' => 'Use a full calendar month, or a full half-month (1–15 or 16–month end), matching the period frequency.']);
        }
        $query = PayPeriod::query()->where('school_id', $schoolId);
        if ($existing !== null) {
            $query->whereKeyNot($existing->id);
        }
        // A composed transaction may already have a repeatable-read snapshot.
        // Read current rows after the organisation lock, including concurrent inserts.
        $overlap = $query->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
            ->lockForUpdate()->first(['id']);
        if ($overlap !== null) {
            throw ValidationException::withMessages(['start_date' => 'The earning dates overlap another pay period in this organisation.']);
        }

        return $validated;
    }
}
