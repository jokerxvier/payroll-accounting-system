<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Pas\School;
use App\Models\User;
use App\Support\DemoSeedGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Legacy demo-user fixtures for isolated SQLite tests only. Production/demo
 * school provisioning must use its separately guarded fictional data setup.
 */
final class DemoUsersSeeder extends Seeder
{
    /**
     * Stable id allocations so the four demo accounts always get the same
     * pas_users.id (and the same lms users.id mirror in tests). Picked in
     * a high-numbered range to avoid collision with real LMS row ids that
     * monotonically grow from 1.
     */
    private const DEMO_ID_BASE = 9_000_001;

    /**
     * @var list<array{email: string, full_name: string, role: string, lms_role_id: int|null}>
     */
    private const ACCOUNTS = [
        [
            'email' => 'super-admin@demo.test',
            'full_name' => 'Demo Super Admin',
            'role' => 'super-admin',
            'lms_role_id' => 1,
        ],
        [
            'email' => 'payroll-officer@demo.test',
            'full_name' => 'Demo Payroll Officer',
            'role' => 'payroll-officer',
            'lms_role_id' => 6,
        ],
        [
            'email' => 'hr@demo.test',
            'full_name' => 'Demo HR',
            'role' => 'hr',
            'lms_role_id' => 15,
        ],
        [
            'email' => 'auditor@demo.test',
            'full_name' => 'Demo Auditor',
            'role' => 'auditor',
            // This test-only auditor is payroll-native and school-bound.
            'lms_role_id' => null,
        ],
    ];

    public function run(): void
    {
        DemoSeedGuard::assertTestingMirror();
        if (School::current() === null) {
            throw new LogicException('A school must be selected before seeding demo users.');
        }
        // Ensure the role taxonomy exists. RoleSeeder is itself idempotent.
        $this->call(RoleSeeder::class);

        $now = Carbon::now();

        foreach (self::ACCOUNTS as $i => $account) {
            // Reuse an existing row's id if either side already has a row
            // for this email (typical for dev environments that ran the
            // pre-A.2 seeder + the A.1 backfill). Otherwise allocate a
            // stable high id from the demo range.
            $existingId = $this->resolveExistingId($account['email'])
                ?? (self::DEMO_ID_BASE + $i);

            $passwordHash = Hash::make('password');

            if ($account['lms_role_id'] !== null) {
                $this->upsertLmsUser($existingId, $account, $passwordHash, $now);
            }
            $this->upsertPasUser($existingId, $account, $passwordHash, $now);

            User::query()->find($existingId)?->syncRoles([$account['role']]);
        }

        // Refresh the permission cache so subsequent role lookups in the
        // same process pick up the synced roles immediately.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Look up the existing pas_users.id (preferred) or LMS users.id for the
     * given email so the seeder updates the established row rather than
     * inserting a duplicate.
     */
    private function resolveExistingId(string $email): ?int
    {
        $pasId = DB::table('pas_users')->where('email', $email)->value('id');
        if ($pasId !== null) {
            return (int) $pasId;
        }

        // Look up the LMS user via the `lms` connection — post-split the
        // default `mysql` connection points at the central payroll DB which
        // has no `users` table.
        try {
            $lms = DB::connection('lms');
            if ($lms->getSchemaBuilder()->hasTable('users')) {
                $lmsId = $lms->table('users')->where('email', $email)->value('id');
                if ($lmsId !== null) {
                    return (int) $lmsId;
                }
            }
        } catch (\Throwable $e) {
            // LMS unreachable — fall through to the synthesized DEMO_ID_BASE.
            report($e);
        }

        return null;
    }

    /**
     * Upsert the LMS-side `users` row that the new login flow looks up by
     * email. Today the LMS database physically shares the same MySQL with
     * the payroll DB (single-tenant Phase 1), so the row goes through the
     * **default** connection — which in dev is `mysql payroll_db` and in
     * tests is the sqlite in-memory mirror that
     * `database/migrations/testing/0001_01_01_create_test_users_table.php`
     * creates. Both expose the same `users` table shape.
     *
     * Once Phase A.3 lands and the LMS DB physically splits from payroll,
     * this seeder is no longer responsible for seeding LMS data — the
     * production LMS already has its real user rows. The path here is
     * preserved for dev/test parity only.
     *
     * No-op when the `users` table is absent on the default connection
     * (e.g., minimal CI environments without the testing migration).
     *
     * @param  array{email: string, full_name: string, role: string, lms_role_id: int|null}  $account
     */
    private function upsertLmsUser(int $id, array $account, string $passwordHash, Carbon $now): void
    {
        // Post-split, the default connection (mysql) is the central payroll
        // DB which has no `users` table — that table belongs to the LMS.
        // Route the demo LMS user upsert through the `lms` connection so
        // dev/test parity is preserved regardless of whether the two DBs
        // are physically the same or split.
        $lms = DB::connection('lms');

        try {
            if (! $lms->getSchemaBuilder()->hasTable('users')) {
                return;
            }
        } catch (\Throwable $e) {
            // LMS unreachable — defer to the LMS team's real seed data.
            report($e);

            return;
        }

        // Match the existing row by email, not id, so we update the row the
        // login flow will look up (LMS user ids are LMS-owned and may not
        // match the seeder's nominal id).
        $existing = $lms->table('users')->where('email', $account['email'])->first();

        $payload = [
            'email' => $account['email'],
            'password' => $passwordHash,
            'role_id' => $account['lms_role_id'],
            'updated_at' => $now,
        ];

        if ($lms->getSchemaBuilder()->hasColumn('users', 'full_name')) {
            $payload['full_name'] = $account['full_name'];
        }

        if ($lms->getSchemaBuilder()->hasColumn('users', 'email_verified_at')) {
            $payload['email_verified_at'] = $now;
        }

        if ($existing === null) {
            $payload['id'] = $id;
            $payload['created_at'] = $now;
            $lms->table('users')->insert($payload);
        } else {
            $lms->table('users')->where('email', $account['email'])->update($payload);
        }
    }

    /**
     * Upsert the pas_users row id-preserved (matching the LMS row's id),
     * mirroring exactly what UpsertPasUserFromLms does on first login.
     *
     * @param  array{email: string, full_name: string, role: string, lms_role_id: int|null}  $account
     */
    private function upsertPasUser(int $id, array $account, string $passwordHash, Carbon $now): void
    {
        $existing = DB::table('pas_users')->where('id', $id)->first();
        $schoolId = School::current()?->id;
        if ($existing !== null && $existing->school_id !== null && (int) $existing->school_id !== $schoolId) {
            throw new LogicException('Demo identities cannot move between schools.');
        }

        $payload = [
            'school_id' => $schoolId,
            'lms_user_id' => $account['lms_role_id'] === null ? null : $id,
            'name' => $account['full_name'],
            'email' => $account['email'],
            'password' => $passwordHash,
            'email_verified_at' => $now,
            'updated_at' => $now,
        ];

        if ($existing === null) {
            $payload['id'] = $id;
            $payload['created_at'] = $now;
            DB::table('pas_users')->insert($payload);
        } else {
            DB::table('pas_users')->where('id', $id)->update($payload);
        }
    }
}
