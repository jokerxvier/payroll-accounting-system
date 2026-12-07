<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('backfills PHP identity and permanent locks without changing legacy monetary values', function (): void {
    $original = DB::getDefaultConnection();
    config(['database.connections.currency_rehearsal' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::setDefaultConnection('currency_rehearsal');
    try {
        Schema::create('pas_schools', function (Blueprint $table): void {
            $table->id();
        });
        DB::table('pas_schools')->insert([['id' => 1], ['id' => 2]]);
        // Rehearse the schema that existed before this migration, independent of later modules.
        $tables = [
            'pas_employee_profiles', 'pas_allowances', 'pas_employee_allowances',
            'pas_employee_deductions', 'pas_employee_loans', 'pas_payroll_adjustments',
            'pas_payroll_runs', 'pas_payslips', 'pas_invoices', 'pas_invoice_lines',
            'pas_recurring_invoices', 'pas_recurring_invoice_lines', 'pas_payments',
            'pas_payment_allocations', 'pas_journal_entries', 'pas_journal_entry_lines',
            'pas_statutory_contributions',
        ];
        foreach ($tables as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('school_id');
                $table->bigInteger('amount_centavos');
                $table->string('reference');
            });
            DB::table($tableName)->insert(['school_id' => 1, 'amount_centavos' => 5_900_050, 'reference' => 'UNCHANGED-2026-1']);
        }
        $schema = require database_path('migrations/2026_11_25_080125_add_currency_to_organisation_financial_records.php');
        $locks = require database_path('migrations/2026_11_25_080125_lock_existing_organisation_currencies.php');
        $schema->up();
        $locks->up();
        foreach ($tables as $tableName) {
            $row = DB::table($tableName)->first();
            expect($row->currency)->toBe('PHP')->and((int) $row->amount_centavos)->toBe(5_900_050)
                ->and($row->reference)->toBe('UNCHANGED-2026-1');
        }
        expect(DB::table('pas_schools')->where('id', 1)->value('currency_locked_at'))->not->toBeNull()
            ->and(DB::table('pas_schools')->where('id', 2)->value('currency_locked_at'))->toBeNull()
            ->and(DB::table('pas_schools')->where('id', 1)->value('base_currency'))->toBe('PHP');
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('currency_rehearsal');
    }
});

it('installs or resumes payroll policy storage without replacing existing rows', function (string $state): void {
    $original = DB::getDefaultConnection();
    config(['database.connections.policy_rehearsal' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
    DB::setDefaultConnection('policy_rehearsal');
    try {
        Schema::create('pas_schools', fn (Blueprint $table) => $table->id());
        DB::table('pas_schools')->insert(['id' => 1]);
        Schema::create('pas_payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
        });
        Schema::create('pas_payslips', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('net_pay_centavos');
        });
        DB::table('pas_payroll_runs')->insert(['id' => 1, 'status' => 'posted']);
        DB::table('pas_payslips')->insert(['id' => 1, 'net_pay_centavos' => 5_900_050]);
        if ($state !== 'fresh') {
            Schema::table('pas_payroll_runs', fn (Blueprint $table) => $table->json('policy_snapshot')->nullable());
            DB::table('pas_payroll_runs')->where('id', 1)->update(['policy_snapshot' => '{"retained":true}']);
            Schema::create('pas_organisation_contribution_policies', function (Blueprint $table) use ($state): void {
                $table->id();
                $school = $table->foreignId('school_id');
                if ($state === 'partial_with_foreign_key') {
                    $school->constrained('pas_schools')->cascadeOnDelete();
                }
                $table->date('effective_from');
                $table->json('disabled_codes');
                $table->json('employer_paid_codes');
                $table->text('reason');
                $table->unsignedBigInteger('created_by_user_id');
                $table->timestamps();
            });
            DB::table('pas_organisation_contribution_policies')->insert([
                'school_id' => 1, 'effective_from' => '2026-01-01', 'disabled_codes' => '["SSS"]',
                'employer_paid_codes' => '[]', 'reason' => 'Keep this decision', 'created_by_user_id' => 1,
            ]);
        }
        $migration = require database_path('migrations/2026_11_25_080007_create_pas_organisation_contribution_policies_and_payroll_snapshots.php');
        $migration->up();
        $migration->up();
        $schoolKeys = array_filter(Schema::getForeignKeys('pas_organisation_contribution_policies'), fn (array $key): bool => $key['columns'] === ['school_id'] && $key['foreign_table'] === 'pas_schools' && $key['foreign_columns'] === ['id']);
        expect($schoolKeys)->toHaveCount(1)
            ->and(Schema::hasIndex('pas_organisation_contribution_policies', ['school_id', 'effective_from']))->toBeTrue()
            ->and(Schema::hasColumn('pas_payroll_runs', 'calculation_revision'))->toBeTrue()
            ->and(Schema::hasColumn('pas_payroll_runs', 'policy_snapshot'))->toBeTrue()
            ->and(Schema::hasColumn('pas_payslips', 'policy_snapshot'))->toBeTrue()
            ->and(DB::table('pas_payroll_runs')->value('status'))->toBe('posted')
            ->and((int) DB::table('pas_payslips')->value('net_pay_centavos'))->toBe(5_900_050);
        foreach (Schema::getIndexes('pas_organisation_contribution_policies') as $index) {
            expect(strlen($index['name']))->toBeLessThanOrEqual(64);
        }
        if ($state !== 'fresh') {
            expect(DB::table('pas_organisation_contribution_policies')->count())->toBe(1)
                ->and(DB::table('pas_organisation_contribution_policies')->value('reason'))->toBe('Keep this decision')
                ->and(DB::table('pas_payroll_runs')->value('policy_snapshot'))->toBe('{"retained":true}');
        }
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('policy_rehearsal');
    }
})->with(['fresh', 'partial_with_foreign_key', 'partial_without_foreign_key']);
