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
        Schema::create('pas_contact_statement_archives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->foreignId('contact_statement_id')->constrained('pas_contact_statements', indexName: 'pas_statement_archive_statement_fk')->restrictOnDelete();
            $table->longText('pdf_content');
            $table->char('pdf_sha256', 64);
            $table->longText('xlsx_content');
            $table->char('xlsx_sha256', 64);
            $table->longText('metadata');
            $table->timestamps();
            $table->unique(['school_id', 'contact_statement_id'], 'pas_statement_archive_school_statement_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pas_contact_statement_archives');
    }
};
