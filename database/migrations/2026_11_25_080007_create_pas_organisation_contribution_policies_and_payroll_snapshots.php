<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits DDL before a later statement can fail. Resume an
        // interrupted installation without dropping its table or existing rows.
        if (! Schema::hasTable('pas_organisation_contribution_policies')) {
            Schema::create('pas_organisation_contribution_policies', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('school_id')->constrained('pas_schools')->cascadeOnDelete();
                $table->date('effective_from');
                $table->json('disabled_codes');
                $table->json('employer_paid_codes');
                $table->text('reason');
                $table->unsignedBigInteger('created_by_user_id');
                $table->timestamps();
            });
        }
        $hasSchoolKey = false;
        foreach (Schema::getForeignKeys('pas_organisation_contribution_policies') as $foreignKey) {
            if ($foreignKey['columns'] !== ['school_id']) {
                continue;
            }
            if ($foreignKey['foreign_table'] !== 'pas_schools' || $foreignKey['foreign_columns'] !== ['id']) {
                throw new RuntimeException('The existing contribution policy school reference is unexpected.');
            }
            $hasSchoolKey = true;
        }
        if (! $hasSchoolKey) {
            Schema::table('pas_organisation_contribution_policies', function (Blueprint $table): void {
                $table->foreign('school_id', 'pas_org_policy_school_fk')->references('id')->on('pas_schools')->cascadeOnDelete();
            });
        }
        if (! Schema::hasIndex('pas_organisation_contribution_policies', ['school_id', 'effective_from'])) {
            Schema::table('pas_organisation_contribution_policies', function (Blueprint $table): void {
                $table->index(['school_id', 'effective_from'], 'pas_org_contribution_school_effective_idx');
            });
        }
        Schema::table('pas_payroll_runs', function (Blueprint $table): void {
            if (! Schema::hasColumn('pas_payroll_runs', 'calculation_revision')) {
                $table->uuid('calculation_revision')->nullable();
            }
            if (! Schema::hasColumn('pas_payroll_runs', 'policy_snapshot')) {
                $table->json('policy_snapshot')->nullable();
            }
        });
        Schema::table('pas_payslips', function (Blueprint $table): void {
            if (! Schema::hasColumn('pas_payslips', 'policy_snapshot')) {
                $table->json('policy_snapshot')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('pas_payslips', fn (Blueprint $table) => $table->dropColumn('policy_snapshot'));
        Schema::table('pas_payroll_runs', fn (Blueprint $table) => $table->dropColumn(['calculation_revision', 'policy_snapshot']));
        Schema::dropIfExists('pas_organisation_contribution_policies');
    }
};
