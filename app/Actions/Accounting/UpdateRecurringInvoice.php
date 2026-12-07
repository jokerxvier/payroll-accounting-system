<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Pas\ContactStudent;
use App\Models\Pas\RecurringInvoice;
use App\Services\Accounting\RecurringInvoiceLineWriter;
use App\Services\OrganisationCurrency;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateRecurringInvoice
{
    public function __construct(private readonly RecurringInvoiceLineWriter $lines) {}

    /** @param array<string, mixed> $data */
    public function execute(RecurringInvoice $schedule, array $data): void
    {
        DB::transaction(function () use ($schedule, $data): void {
            OrganisationCurrency::lock($schedule->school_id);
            $locked = RecurringInvoice::query()->whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            $studentId = isset($data['lms_student_id']) ? (int) $data['lms_student_id'] : null;

            $locked->fill([
                'name' => $data['name'],
                'type' => $data['type'],
                'contact_id' => $data['contact_id'],
                'lms_student_id' => $studentId,
                'student_name' => $studentId === null ? null : ContactStudent::query()->forStudent($studentId)->value('student_name'),
                'reference' => $data['reference'] ?? null,
                'is_vat_inclusive' => $data['is_vat_inclusive'],
                'notes' => $data['notes'] ?? null,
                'terms' => $data['terms'] ?? null,
                'frequency' => $data['frequency'],
                'interval_months' => $data['frequency'] === RecurringInvoice::FREQUENCY_CUSTOM ? (int) $data['interval_months'] : null,
                'day_of_month' => $data['day_of_month'],
                'starts_on' => CarbonImmutable::parse($data['starts_on']),
                'ends_on' => isset($data['ends_on']) ? CarbonImmutable::parse($data['ends_on']) : null,
                'due_days' => $data['due_days'] ?? null,
                'is_active' => $data['is_active'],
            ]);

            $cadenceFields = ['frequency', 'interval_months', 'starts_on', 'day_of_month'];
            $changedCadence = array_intersect($cadenceFields, array_keys($locked->getDirty()));
            if ($changedCadence !== []) {
                // A prior transaction snapshot must not hide a period claimed before this lock.
                if ($locked->periods()->lockForUpdate()->first(['id']) !== null) {
                    throw ValidationException::withMessages(array_fill_keys($changedCadence,
                        'This schedule has already covered a billing period. Pause it and create a new schedule to change its cadence.'));
                }

                $locked->next_run_on = $locked->issueDateForPeriod(0);
            }

            $locked->save();
            $this->lines->replace($locked, (array) $data['lines']);
        });
        $schedule->refresh();
    }
}
