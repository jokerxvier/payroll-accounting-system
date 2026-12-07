<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pas_credit_notes', function (Blueprint $table) {
            $table->foreignId('replaces_credit_note_id')->nullable()->unique()
                ->constrained('pas_credit_notes')->restrictOnDelete();
            $table->string('reissue_reason', 2000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pas_credit_notes', function (Blueprint $table) {
            $table->dropForeign(['replaces_credit_note_id']);
            $table->dropUnique(['replaces_credit_note_id']);
            $table->dropColumn(['replaces_credit_note_id', 'reissue_reason']);
        });
    }
};
