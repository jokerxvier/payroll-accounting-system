<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing amounts were PHP. Only mark their identity; never convert amounts.
        foreach ([
            'pas_employee_profiles',
            'pas_allowances',
            'pas_employee_allowances',
            'pas_employee_deductions',
            'pas_employee_loans',
            'pas_payroll_adjustments',
            'pas_payroll_runs',
            'pas_payslips',
            'pas_invoices',
            'pas_invoice_lines',
            'pas_recurring_invoices',
            'pas_recurring_invoice_lines',
            'pas_payments',
            'pas_payment_allocations',
            'pas_journal_entries',
            'pas_journal_entry_lines',
        ] as $table) {
            DB::table('pas_schools')->whereNull('currency_locked_at')
                ->whereIn('id', DB::table($table)->select('school_id'))
                ->update(['currency_locked_at' => now()]);
        }
    }

    public function down(): void
    {
        // A permanent lock is never cleared by data rollback.
    }
};
