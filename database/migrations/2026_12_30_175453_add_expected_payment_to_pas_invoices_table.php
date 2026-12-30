<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the school expects a customer to pay, or plans to pay a supplier.
 *
 * A working note beside the document, not part of it: both columns are
 * optional, and neither changes the due date, the ageing or the ledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pas_invoices', function (Blueprint $table): void {
            $table->date('expected_payment_date')->nullable();
            $table->string('expected_payment_note', 500)->nullable();

            $table->index(['school_id', 'type', 'expected_payment_date'], 'pas_invoices_expected_payment_index');
        });
    }

    public function down(): void
    {
        Schema::table('pas_invoices', function (Blueprint $table): void {
            $table->dropIndex('pas_invoices_expected_payment_index');
            $table->dropColumn(['expected_payment_date', 'expected_payment_note']);
        });
    }
};
