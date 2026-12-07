<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pas_currencies', function (Blueprint $table): void {
            $table->id();
            $table->char('code', 3)->unique();
            $table->string('name', 100);
            $table->string('symbol', 16);
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('pas_currencies')->insert(array_map(
            static fn (array $currency): array => [
                ...$currency,
                'decimal_places' => 2,
                'is_enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                ['code' => 'PHP', 'name' => 'Philippine peso', 'symbol' => '₱'],
                ['code' => 'AED', 'name' => 'UAE dirham', 'symbol' => 'AED'],
                ['code' => 'USD', 'name' => 'US dollar', 'symbol' => '$'],
            ],
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('pas_currencies');
    }
};
