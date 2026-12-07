<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_school_role_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('pas_schools')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('pas_users')->restrictOnDelete();
            $table->string('role', 50);
            $table->boolean('enabled');
            $table->foreignId('assigned_by_user_id')->constrained('pas_users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'user_id', 'role'], 'pas_school_role_assignments_school_user_role_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pas_school_role_assignments');
    }
};
