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
        Schema::create('pas_contact_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('pas_contacts')->restrictOnDelete();
            $table->string('type', 10);
            $table->string('number', 100);
            $table->date('from_date');
            $table->date('to_date');
            $table->timestamp('issued_at');
            $table->foreignId('issued_by_user_id')->constrained('pas_users')->restrictOnDelete();
            $table->char('currency', 3);
            $table->string('currency_display', 10);
            $table->char('source_fingerprint', 64);
            $table->uuid('creation_key');
            $table->longText('snapshot');
            $table->timestamps();
            $table->unique(['school_id', 'number'], 'pas_statement_school_number_unique');
            $table->unique(['school_id', 'creation_key'], 'pas_statement_creation_key_unique');
            $table->index(['school_id', 'contact_id', 'type', 'issued_at'], 'pas_statement_contact_issued_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pas_contact_statements');
    }
};
