<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_invoice_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('pas_invoices')->restrictOnDelete();
            $table->string('path')->unique();
            $table->string('name');
            $table->string('mime_type', 80);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by_user_id')->constrained('pas_users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pas_invoice_attachments');
    }
};
