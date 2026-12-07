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
            $table->foreignId('replaces_invoice_id')->nullable()->unique()
                ->constrained('pas_invoices')->restrictOnDelete();
            $table->string('reissue_reason', 255)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pas_invoices', function (Blueprint $table) {
            $table->dropForeign(['replaces_invoice_id']);
            $table->dropUnique(['replaces_invoice_id']);
            $table->dropColumn(['replaces_invoice_id', 'reissue_reason']);
        });
    }
};
