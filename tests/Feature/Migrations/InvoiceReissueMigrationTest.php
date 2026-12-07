<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function withReissueMigrationSchema(Closure $assertions): void
{
    $original = DB::getDefaultConnection();
    config(['database.connections.reissue_rehearsal' => [
        'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
    ]]);
    DB::setDefaultConnection('reissue_rehearsal');

    try {
        Schema::create('pas_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('number');
            $table->string('status');
            $table->char('currency', 3);
            $table->bigInteger('total_centavos');
        });
        DB::table('pas_invoices')->insert([
            ['id' => 1, 'number' => 'INV-EXISTING-001', 'status' => 'approved', 'currency' => 'AED', 'total_centavos' => 100050],
            ['id' => 2, 'number' => 'INV-EXISTING-002', 'status' => 'draft', 'currency' => 'PHP', 'total_centavos' => 550000],
        ]);

        $migration = require database_path('migrations/2026_11_29_085458_add_reissue_link_to_pas_invoices_table.php');
        $assertions($migration);
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('reissue_rehearsal');
    }
}

it('adds replacement history without changing existing invoice values and can roll back the schema', function (): void {
    withReissueMigrationSchema(function (Migration $migration): void {
        $columns = ['id', 'number', 'status', 'currency', 'total_centavos'];
        $before = DB::table('pas_invoices')->orderBy('id')->get($columns)->toArray();

        $migration->up();

        expect(DB::table('pas_invoices')->orderBy('id')->get($columns)->toArray())->toEqual($before)
            ->and(DB::table('pas_invoices')->whereNotNull('replaces_invoice_id')->count())->toBe(0)
            ->and(DB::table('pas_invoices')->whereNotNull('reissue_reason')->count())->toBe(0)
            ->and(Schema::hasIndex('pas_invoices', ['replaces_invoice_id'], 'unique'))->toBeTrue();

        $migration->down();

        expect(Schema::hasColumn('pas_invoices', 'replaces_invoice_id'))->toBeFalse()
            ->and(Schema::hasColumn('pas_invoices', 'reissue_reason'))->toBeFalse()
            ->and(DB::table('pas_invoices')->orderBy('id')->get($columns)->toArray())->toEqual($before);
    });
});

it('allows only one replacement per original and retains the original invoice reference', function (): void {
    withReissueMigrationSchema(function (Migration $migration): void {
        $migration->up();
        $replacement = [
            'number' => 'INV-REPLACEMENT-001', 'status' => 'draft', 'currency' => 'AED',
            'total_centavos' => 90050, 'replaces_invoice_id' => 1, 'reissue_reason' => 'Correct tuition amount',
        ];
        DB::table('pas_invoices')->insert($replacement);

        expect(fn () => DB::table('pas_invoices')->insert(array_replace($replacement, ['number' => 'INV-DUPLICATE'])))
            ->toThrow(QueryException::class);
        expect(fn () => DB::table('pas_invoices')->where('id', 1)->delete())->toThrow(QueryException::class);
        expect(fn () => DB::table('pas_invoices')->insert(array_replace($replacement, ['replaces_invoice_id' => 999])))
            ->toThrow(QueryException::class);
        expect(DB::table('pas_invoices')->count())->toBe(3);
    });
});
