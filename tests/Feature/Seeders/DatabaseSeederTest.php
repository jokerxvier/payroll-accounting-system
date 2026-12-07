<?php

declare(strict_types=1);

use Database\Seeders\AccountingCatalogSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\DemoJournalSeeder;
use Database\Seeders\PlatformAdminSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolSeeder;
use Database\Seeders\StatutoryContributionSeeder;
use Database\Seeders\Week7CatalogSeeder;

it('does not automatically provision legacy demo identities or payroll in a local environment', function (): void {
    $seeder = Mockery::mock(DatabaseSeeder::class)->makePartial();
    $seeder->shouldReceive('call')->once()->with([
        RoleSeeder::class,
        PlatformAdminSeeder::class,
        SchoolSeeder::class,
        StatutoryContributionSeeder::class,
        Week7CatalogSeeder::class,
        AccountingCatalogSeeder::class,
    ])->andReturnSelf();
    $seeder->shouldReceive('call')->once()->with(DemoJournalSeeder::class)->andReturnSelf();
    $seeder->shouldReceive('call')->once()->with(DemoCatalogSeeder::class)->andReturnSelf();

    app()->instance('env', 'local');
    try {
        $seeder->run();
    } finally {
        app()->instance('env', 'testing');
    }
});
