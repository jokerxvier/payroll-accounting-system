<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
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
        'pas_statutory_contributions',
    ];

    public function up(): void
    {
        Schema::table('pas_schools', function (Blueprint $table): void {
            $table->char('base_currency', 3)->default('PHP');
            $table->string('currency_display', 12)->default('code');
            $table->timestamp('currency_locked_at')->nullable();
        });
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->char('currency', 3)->default('PHP');
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('currency'));
        }
        Schema::table('pas_schools', fn (Blueprint $table) => $table->dropColumn(['base_currency', 'currency_display', 'currency_locked_at']));
    }
};
