<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->foreignId('source_invoice_id')->constrained('pas_invoices')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('pas_contacts')->restrictOnDelete();
            $table->string('number', 100);
            $table->date('issue_date')->index();
            $table->text('reason');
            $table->char('currency', 3);
            $table->string('currency_display', 16)->default('code');
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->bigInteger('net_centavos')->default(0);
            $table->bigInteger('tax_centavos')->default(0);
            $table->bigInteger('total_centavos')->default(0);
            $table->foreignId('receivable_account_id')->constrained('pas_chart_of_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('pas_journal_entries')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('pas_users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('pas_users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('pas_users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->date('void_date')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'number'], 'pas_cn_school_number_unique');
            $table->index(['school_id', 'status', 'issue_date'], 'pas_cn_school_status_date');
            $table->index(['source_invoice_id', 'status'], 'pas_cn_source_status');
        });

        Schema::create('pas_credit_note_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->char('currency', 3);
            $table->foreignId('credit_note_id')->constrained('pas_credit_notes')->restrictOnDelete();
            $table->foreignId('source_invoice_line_id')->constrained('pas_invoice_lines')->restrictOnDelete();
            $table->unsignedInteger('line_number');
            $table->text('description');
            $table->foreignId('account_id')->constrained('pas_chart_of_accounts')->restrictOnDelete();
            $table->foreignId('tax_account_id')->nullable()->constrained('pas_chart_of_accounts')->restrictOnDelete();
            $table->bigInteger('net_centavos');
            $table->bigInteger('tax_centavos');
            $table->bigInteger('total_centavos');
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['credit_note_id', 'source_invoice_line_id'], 'pas_cnl_source_unique');
        });

        Schema::create('pas_credit_note_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->char('currency', 3);
            $table->foreignId('credit_note_id')->constrained('pas_credit_notes')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('pas_invoices')->restrictOnDelete();
            $table->bigInteger('amount_centavos');
            $table->date('allocation_date');
            $table->foreignId('created_by')->nullable()->constrained('pas_users')->restrictOnDelete();
            $table->date('reversal_date')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('pas_users')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['invoice_id', 'reversal_date'], 'pas_cna_invoice_reversal');
            $table->index(['credit_note_id', 'allocation_date'], 'pas_cna_credit_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pas_credit_note_allocations');
        Schema::dropIfExists('pas_credit_note_lines');
        Schema::dropIfExists('pas_credit_notes');
    }
};
