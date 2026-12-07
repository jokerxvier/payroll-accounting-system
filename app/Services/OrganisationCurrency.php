<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Pas\School;
use App\Support\CurrencyFormatter;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class OrganisationCurrency
{
    /** @var list<string> */
    public const TABLES = [
        'pas_employee_profiles', 'pas_allowances', 'pas_employee_allowances',
        'pas_employee_deductions', 'pas_employee_loans', 'pas_payroll_adjustments',
        'pas_payroll_runs', 'pas_payslips', 'pas_invoices', 'pas_invoice_lines',
        'pas_recurring_invoices', 'pas_recurring_invoice_lines', 'pas_payments',
        'pas_payment_allocations', 'pas_journal_entries', 'pas_journal_entry_lines',
        'pas_credit_notes', 'pas_credit_note_lines', 'pas_credit_note_allocations',
        'pas_payment_acknowledgements',
    ];

    public static function lock(int $schoolId): School
    {
        return School::query()->whereKey($schoolId)->lockForUpdate()->firstOrFail();
    }

    public function hasMonetaryData(School $school): bool
    {
        foreach (self::TABLES as $table) {
            if (DB::table($table)->where('school_id', $school->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function prepare(Model $record): void
    {
        $schoolId = $record->getAttribute('school_id') ?? CurrencyFormatter::school()?->id;
        if ($schoolId === null) {
            throw new DomainException('An organisation is required for monetary records.');
        }
        if ($record->exists && ($record->isDirty('school_id') || $record->isDirty('currency'))) {
            throw new DomainException('The organisation and currency of an existing monetary record cannot change.');
        }
        $school = self::lock((int) $schoolId);
        $currency = $school->base_currency;
        CurrencyFormatter::assertSupported($currency);
        if ($record->getAttribute('currency') !== null && $record->getAttribute('currency') !== $currency) {
            throw new DomainException('The record currency must match its organisation.');
        }
        $record->setAttribute('school_id', $school->id);
        $record->setAttribute('currency', $currency);
        $this->assertLinks($record, $school);

        if ($school->currency_locked_at === null) {
            $school->forceFill(['currency_locked_at' => now()])->save();
        }
    }

    private function assertLinks(Model $record, School $school): void
    {
        $parents = [
            'employee_profile_id' => 'pas_employee_profiles',
            'allowance_id' => 'pas_allowances',
            'payroll_run_id' => 'pas_payroll_runs',
            'invoice_id' => 'pas_invoices',
            'source_invoice_id' => 'pas_invoices',
            'source_invoice_line_id' => 'pas_invoice_lines',
            'credit_note_id' => 'pas_credit_notes',
            'payment_acknowledgement_id' => 'pas_payment_acknowledgements',
            'recurring_invoice_id' => 'pas_recurring_invoices',
            'replaces_invoice_id' => 'pas_invoices',
            'payment_id' => 'pas_payments',
            'journal_entry_id' => 'pas_journal_entries',
        ];
        foreach ($parents as $key => $table) {
            $id = $record->getAttribute($key);
            if ($id === null) {
                continue;
            }
            $parent = DB::table($table)->where('id', $id)->first(['school_id', 'currency']);
            if ($parent === null || (int) $parent->school_id !== (int) $school->id || $parent->currency !== $school->base_currency) {
                throw new DomainException('Linked monetary records must belong to the same organisation and currency.');
            }
        }
    }
}
