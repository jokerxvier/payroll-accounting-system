<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_payment_acknowledgement_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools', indexName: 'pas_pa_delivery_school_foreign')->restrictOnDelete();
            $table->foreignId('payment_acknowledgement_id')->constrained('pas_payment_acknowledgements', indexName: 'pas_pa_delivery_ack_foreign')->restrictOnDelete();
            $table->foreignId('document_archive_id')->constrained('pas_document_archives', indexName: 'pas_pa_delivery_archive_foreign')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('pas_users', indexName: 'pas_pa_delivery_actor_foreign')->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->text('recipient');
            $table->longText('payload');
            $table->string('status', 16)->default('queued');
            $table->timestamp('queued_at');
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'idempotency_key'], 'pas_pa_delivery_idempotency_unique');
            $table->index(['school_id', 'payment_acknowledgement_id', 'created_at'], 'pas_pa_delivery_ack_index');
            $table->index(['school_id', 'status'], 'pas_pa_delivery_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pas_payment_acknowledgement_deliveries');
    }
};
