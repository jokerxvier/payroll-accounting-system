<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the baseline roles, platform account, school and payroll/accounting
     * catalogs. The platform password must be rotated before non-dev traffic.
     *
     * Local environments also retain the existing demo journal/catalog calls.
     * Legacy demo users/payroll fixtures are intentionally excluded: they may
     * run only inside an explicitly isolated SQLite testing mirror. Local
     * presentation data uses the separately guarded fictional-school setup.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            // PlatformAdminSeeder runs after RoleSeeder so the
            // 'platform-admin' role exists before assignment, and it's
            // production-safe because the row is keyed on a stable email
            // (idempotent updateOrInsert).
            PlatformAdminSeeder::class,
            SchoolSeeder::class,
            StatutoryContributionSeeder::class,
            Week7CatalogSeeder::class,
            // Phase 5 Slice 1. Runs after SchoolSeeder because it targets the
            // default school explicitly, and its tax rates FK to the chart of
            // accounts it seeds first.
            AccountingCatalogSeeder::class,
        ]);

        if (app()->environment('local')) {
            // Posts through the real actions, so the seeded books are
            // guaranteed balanced and correctly numbered. Safe to re-run —
            // it no-ops when the DEMO-* entries already exist.
            $this->call(DemoJournalSeeder::class);
            $this->call(DemoCatalogSeeder::class);
        }
    }
}
