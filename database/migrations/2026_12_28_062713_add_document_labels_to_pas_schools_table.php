<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 12: what a school calls its invoice and its tax number.
 *
 * One layout serves every school; a Philippine school issues a "Sales invoice"
 * with a TIN and a UAE one a "Tax invoice" with a TRN. The defaults are what
 * every document printed before this, so nothing changes until a school does.
 *
 * Touches only `pas_*`, so the migration guardrail passes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pas_schools', function (Blueprint $table): void {
            $table->string('invoice_title', 32)->default('sales_invoice')->after('tin');
            $table->string('tax_id_label', 8)->default('TIN')->after('invoice_title');
        });
    }

    public function down(): void
    {
        Schema::table('pas_schools', function (Blueprint $table): void {
            $table->dropColumn(['invoice_title', 'tax_id_label']);
        });
    }
};
