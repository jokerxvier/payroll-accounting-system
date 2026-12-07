<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_contact_statement_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools', indexName: 'pas_soa_delivery_school_fk')->restrictOnDelete();
            $table->foreignId('contact_statement_id')->constrained('pas_contact_statements', indexName: 'pas_soa_delivery_statement_fk')->restrictOnDelete();
            $table->foreignId('contact_statement_archive_id')->constrained('pas_contact_statement_archives', indexName: 'pas_soa_delivery_archive_fk')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('pas_users', indexName: 'pas_soa_delivery_actor_fk')->restrictOnDelete();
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
            $table->unique(['school_id', 'idempotency_key'], 'pas_soa_delivery_idempotency_unique');
            $table->index(['school_id', 'contact_statement_id', 'created_at'], 'pas_soa_delivery_statement_index');
            $table->index(['school_id', 'status'], 'pas_soa_delivery_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pas_contact_statement_deliveries');
    }
};
