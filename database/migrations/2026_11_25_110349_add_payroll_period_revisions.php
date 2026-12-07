<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('pas_pay_periods', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
        });
        Schema::table('pas_payroll_runs', function (Blueprint $table): void {
            $table->unsignedInteger('pay_period_revision')->default(1);
            $table->text('calculation_error')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pas_payroll_runs', function (Blueprint $table): void {
            $table->dropColumn(['pay_period_revision', 'calculation_error']);
        });
        Schema::table('pas_pay_periods', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });
    }
};
