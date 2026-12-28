<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 12: three ways to price a document instead of two.
 *
 * `is_vat_inclusive` could say "tax added" or "tax included" but had no way to
 * say "no tax at all", which is outside VAT and is not a VAT-exempt sale.
 *
 * The old column stays for one release and nothing reads it any more. Opening
 * items become `none`: their VAT belongs to the books they came from, and they
 * were only ever parked in the exempt column.
 *
 * Touches only `pas_*`, so the migration guardrail passes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pas_invoices', function (Blueprint $table): void {
            $table->string('tax_mode', 16)->default('exclusive')->after('is_vat_inclusive');
        });
        Schema::table('pas_recurring_invoices', function (Blueprint $table): void {
            $table->string('tax_mode', 16)->default('exclusive')->after('is_vat_inclusive');
        });

        DB::table('pas_invoices')->where('is_vat_inclusive', true)->update(['tax_mode' => 'inclusive']);
        DB::table('pas_invoices')->where('is_opening_item', true)->update(['tax_mode' => 'none']);
        DB::table('pas_recurring_invoices')->where('is_vat_inclusive', true)->update(['tax_mode' => 'inclusive']);
    }

    public function down(): void
    {
        // Rows written since `up()` left the old flag at its default, so carry
        // the answer back before the column that holds it goes.
        foreach (['pas_invoices', 'pas_recurring_invoices'] as $table) {
            DB::table($table)->where('tax_mode', 'inclusive')->update(['is_vat_inclusive' => true]);
            DB::table($table)->where('tax_mode', '!=', 'inclusive')->update(['is_vat_inclusive' => false]);
        }

        Schema::table('pas_invoices', function (Blueprint $table): void {
            $table->dropColumn('tax_mode');
        });
        Schema::table('pas_recurring_invoices', function (Blueprint $table): void {
            $table->dropColumn('tax_mode');
        });
    }
};
