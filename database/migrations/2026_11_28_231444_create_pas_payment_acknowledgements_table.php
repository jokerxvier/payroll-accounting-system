<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_payment_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->foreignId('payment_id')->constrained('pas_payments')->restrictOnDelete();
            $table->string('number', 100);
            $table->date('issue_date');
            $table->timestamp('issued_at');
            $table->foreignId('issued_by_user_id')->constrained('pas_users')->restrictOnDelete();
            $table->char('currency', 3);
            $table->string('currency_display', 10);
            $table->unsignedBigInteger('amount_centavos');
            $table->unsignedBigInteger('allocated_centavos');
            $table->unsignedBigInteger('unallocated_centavos');
            $table->longText('snapshot');
            $table->timestamps();
            $table->unique(['school_id', 'payment_id'], 'pas_payment_ack_school_payment_unique');
            $table->unique(['school_id', 'number'], 'pas_payment_ack_school_number_unique');
            $table->index(['school_id', 'issue_date'], 'pas_payment_ack_school_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pas_payment_acknowledgements');
    }
};
