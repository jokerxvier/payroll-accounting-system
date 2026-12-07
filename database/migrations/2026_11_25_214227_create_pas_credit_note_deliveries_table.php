<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_credit_note_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->foreignId('credit_note_id')->constrained('pas_credit_notes')->restrictOnDelete();
            $table->foreignId('document_archive_id')->constrained('pas_document_archives')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('pas_users')->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->text('recipient');
            $table->longText('payload');
            $table->string('status', 16)->default('queued');
            $table->timestamp('queued_at');
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'idempotency_key'], 'pas_credit_note_deliveries_idempotency_unique');
            $table->index(['school_id', 'credit_note_id', 'created_at'], 'pas_credit_note_deliveries_note_index');
            $table->index(['school_id', 'status'], 'pas_credit_note_deliveries_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pas_credit_note_deliveries');
    }
};
