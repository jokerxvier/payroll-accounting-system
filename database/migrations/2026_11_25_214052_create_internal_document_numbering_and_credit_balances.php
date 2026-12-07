<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_internal_number_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('prefix', 20);
            $table->unsignedTinyInteger('padding')->default(5);
            $table->boolean('reset_annually')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'type'], 'pas_number_series_school_type_unique');
        });
        Schema::create('pas_internal_number_counters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->foreignId('series_id')->constrained('pas_internal_number_series')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();
            $table->unique(['series_id', 'year'], 'pas_number_counter_series_year_unique');
        });
        Schema::table('pas_invoices', function (Blueprint $table): void {
            $table->bigInteger('amount_credited_centavos')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('pas_invoices', fn (Blueprint $table) => $table->dropColumn('amount_credited_centavos'));
        Schema::dropIfExists('pas_internal_number_counters');
        Schema::dropIfExists('pas_internal_number_series');
    }
};
