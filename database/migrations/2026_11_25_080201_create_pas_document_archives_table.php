<?php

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
        Schema::create('pas_document_archives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->string('document_type', 16);
            $table->unsignedBigInteger('document_id');
            $table->char('currency', 3);
            $table->string('currency_display', 16);
            $table->boolean('reconstructed')->default(false);
            $table->longText('html');
            $table->longText('metadata');
            $table->longText('pdf_base64');
            $table->char('sha256', 64);
            $table->unique(['school_id', 'document_type', 'document_id'], 'pas_document_archives_document_unique');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pas_document_archives');
    }
};
