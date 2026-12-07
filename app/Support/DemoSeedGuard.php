<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

/** Legacy demo seeders may write only to the isolated in-memory test mirror. */
final class DemoSeedGuard
{
    public static function assertTestingMirror(): void
    {
        if (! app()->environment('testing')
            || DB::getDefaultConnection() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.lms.driver') !== 'sqlite'
            || config('database.connections.lms.database') !== ':memory:'
            || DB::connection('lms')->getPdo() !== DB::connection()->getPdo()) {
            throw new LogicException('Legacy demo seeders require the isolated SQLite testing mirror. No demo data was written.');
        }
    }
}
