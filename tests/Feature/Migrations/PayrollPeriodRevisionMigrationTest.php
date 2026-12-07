<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('adds initial revisions without altering existing payroll history in either organisation', function (): void {
    $original = DB::getDefaultConnection();
    config(['database.connections.period_revision_rehearsal' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::setDefaultConnection('period_revision_rehearsal');
    try {
        Schema::create('pas_pay_periods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('code');
        });
        Schema::create('pas_payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('pay_period_id');
            $table->string('status');
            $table->bigInteger('total_net_pay_centavos');
            $table->timestamp('computed_at');
            $table->json('policy_snapshot')->nullable();
        });
        foreach ([1, 2] as $schoolId) {
            DB::table('pas_pay_periods')->insert(['id' => $schoolId, 'school_id' => $schoolId, 'start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'code' => 'MAY-2026']);
            DB::table('pas_payroll_runs')->insert(['school_id' => $schoolId, 'pay_period_id' => $schoolId, 'status' => 'posted', 'total_net_pay_centavos' => 5_900_050, 'computed_at' => '2026-06-01 09:30:00', 'policy_snapshot' => '{"retained":true}']);
        }
        $periodColumns = Schema::getColumnListing('pas_pay_periods');
        $runColumns = Schema::getColumnListing('pas_payroll_runs');
        $periods = DB::table('pas_pay_periods')->orderBy('id')->get($periodColumns)->toJson();
        $runs = DB::table('pas_payroll_runs')->orderBy('id')->get($runColumns)->toJson();
        $migration = require database_path('migrations/2026_11_25_110349_add_payroll_period_revisions.php');
        $migration->up();

        expect(DB::table('pas_pay_periods')->orderBy('id')->get($periodColumns)->toJson())->toBe($periods)
            ->and(DB::table('pas_payroll_runs')->orderBy('id')->get($runColumns)->toJson())->toBe($runs)
            ->and(DB::table('pas_pay_periods')->pluck('revision')->all())->toBe([1, 1])
            ->and(DB::table('pas_payroll_runs')->pluck('pay_period_revision')->all())->toBe([1, 1])
            ->and(DB::table('pas_payroll_runs')->whereNotNull('calculation_error')->exists())->toBeFalse();
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('period_revision_rehearsal');
    }
});
