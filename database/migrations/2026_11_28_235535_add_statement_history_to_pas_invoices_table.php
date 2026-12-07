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
        Schema::table('pas_invoices', function (Blueprint $table) {
            $table->date('opening_effective_date')->nullable();
            $table->foreignId('opening_journal_entry_id')->nullable()->constrained('pas_journal_entries')->restrictOnDelete();
            $table->date('void_date')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pas_invoices', function (Blueprint $table) {
            $table->dropForeign(['opening_journal_entry_id']);
            $table->dropColumn(['opening_effective_date', 'opening_journal_entry_id', 'void_date']);
        });
    }
};
