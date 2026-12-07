<?php

declare(strict_types=1);

use App\Models\Pas\AuditLog;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\WorkspacePermissions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Multitenancy\Http\Middleware\NeedsTenant;

beforeEach(function (): void {
    $this->withoutVite();
});

/** @return list<string> */
function workspaceHubPairs(): array
{
    return [
        'payroll/reports', 'payroll/settings',
        'accounting/reports', 'accounting/settings', 'accounting/books',
        'administration/settings',
    ];
}

it('allows hubs only when the role can open a destination within that hub', function (string $role, array $allowed): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole($role);
    $this->actingAs($user);

    foreach (workspaceHubPairs() as $pair) {
        [$workspace, $section] = explode('/', $pair);
        $response = $this->get(route('admin.workspaces.show', compact('workspace', 'section')));

        if (in_array($pair, $allowed, true)) {
            $response->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('admin/workspaces/show')
                ->where('workspace', $workspace)
                ->where('section', $section));
        } else {
            $response->assertForbidden();
        }
    }
})->with([
    'native platform administrator' => ['platform-admin', workspaceHubPairs()],
    'school administrator' => ['super-admin', workspaceHubPairs()],
    'payroll officer' => ['payroll-officer', ['payroll/reports', 'payroll/settings', 'accounting/reports', 'accounting/settings', 'accounting/books']],
    'human resources' => ['hr', ['payroll/reports', 'payroll/settings']],
    'accountant' => ['accountant', ['accounting/reports', 'accounting/settings', 'accounting/books']],
    'auditor' => ['auditor', ['accounting/reports', 'accounting/settings', 'accounting/books', 'administration/settings']],
    'approver only' => ['payroll-approver', []],
    'ordinary employee' => ['employee', []],
]);

it('combines role access without turning an approval role into report access', function (): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole(['payroll-approver', 'accountant']);

    $this->actingAs($user)->get(route('admin.workspaces.show', ['payroll', 'reports']))->assertForbidden();
    $this->get(route('admin.workspaces.show', ['accounting', 'reports']))->assertOk();
});

it('keeps LMS linked platform roles subject to policy checks while mirroring direct destination checks', function (): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->forceFill(['lms_user_id' => 91001])->save();
    $user->assignRole('platform-admin');
    $this->actingAs($user);

    foreach (['payroll/settings', 'accounting/reports', 'accounting/books'] as $pair) {
        $this->get(route('admin.workspaces.show', explode('/', $pair)))->assertForbidden();
    }

    foreach (['payroll/reports', 'accounting/settings', 'administration/settings'] as $pair) {
        $this->get(route('admin.workspaces.show', explode('/', $pair)))->assertOk();
    }
});

it('allows LMS school administrators to use their own administration hub', function (): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->forceFill(['lms_user_id' => 91002])->save();
    $user->assignRole('super-admin');

    $this->actingAs($user)->get(route('admin.workspaces.show', ['administration', 'settings']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('currentTenant.id', $user->school_id));
});

it('returns not found for unknown workspace and section combinations', function (string $workspace, string $section): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('platform-admin');

    $this->actingAs($user)->get(route('admin.workspaces.show', compact('workspace', 'section')))->assertNotFound();
})->with([
    ['unknown', 'reports'], ['payroll', 'books'], ['administration', 'reports'],
    ['accounting', 'unknown'], ['accounting', 'overview'],
]);

it('requires authentication for workspace hubs', function (): void {
    $this->get(route('admin.workspaces.show', ['accounting', 'reports']))->assertRedirect(route('login'));
});

it('does not let hidden navigation settings alter hub permissions', function (): void {
    config(['payroll.sidebar_hidden_sections' => ['payroll', 'catalog', 'accounting', 'audit', 'tenants']]);
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('accountant');

    $this->actingAs($user)->get(route('admin.workspaces.show', ['accounting', 'reports']))->assertOk();
    $this->get(route('admin.workspaces.show', ['payroll', 'reports']))->assertForbidden();
});

it('requires a current tenant even when platform authorization would bypass policies', function (): void {
    $user = User::factory()->withoutLmsMirror()->create(['school_id' => null]);
    $user->assignRole('platform-admin');
    School::forgetCurrent();
    $this->withoutMiddleware(NeedsTenant::class);

    $this->actingAs($user)->get(route('admin.workspaces.show', ['accounting', 'reports']))->assertNotFound();
});

it('rejects school scoped users without active school membership', function (bool $missingSchool): void {
    $school = School::factory()->create(['is_active' => false]);
    $user = User::factory()->withoutLmsMirror()->create(['school_id' => $missingSchool ? null : $school->id]);
    $user->assignRole('super-admin');

    $this->actingAs($user)->get(route('admin.workspaces.show', ['payroll', 'settings']))->assertForbidden();
})->with([true, false]);

it('uses the school selected by a native platform administrator without writing application records', function (): void {
    $school = School::factory()->create();
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('platform-admin');
    $auditCount = AuditLog::withoutGlobalScopes()->count();

    $this->actingAs($user)->withSession(['current_school_id_override' => $school->id])
        ->get(route('admin.workspaces.show', ['accounting', 'books']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('currentTenant.id', $school->id));

    expect(AuditLog::withoutGlobalScopes()->count())->toBe($auditCount);
});

it('shares destination permissions with the current school while preserving raw user roles', function (): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->forceFill(['lms_user_id' => 91003])->save();
    $user->assignRole('platform-admin');

    $this->actingAs($user)->get(route('admin.workspaces.show', ['administration', 'settings']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.roles', ['platform-admin'])
        ->where('workspacePermissions', fn ($permissions): bool => $permissions['accounting.organisation'] === true
            && $permissions['accounting.document-numbering'] === true
            && $permissions['payroll.payroll-summary'] === true
            && $permissions['administration.audit-log'] === true
            && $permissions['accounting.invoices'] === false
            && $permissions['accounting.payment-gateways'] === false
            && $permissions['administration.schools'] === false
            && $permissions['administration.school-access'] === false));
});

it('shares school access only for eligible school administrators', function (bool $lmsLinked): void {
    $user = User::factory()->withoutLmsMirror()->create();
    if ($lmsLinked) {
        $user->forceFill(['lms_user_id' => 91004])->save();
    }
    $user->assignRole('super-admin');

    $this->actingAs($user)->get(route('admin.workspaces.show', ['administration', 'settings']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('workspacePermissions', fn ($permissions): bool => $permissions['accounting.organisation'] === true
            && $permissions['administration.school-access'] === $lmsLinked
            && $permissions['administration.schools'] === false));
})->with([true, false]);

it('does not expose school role management for another or inactive school', function (): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->forceFill(['lms_user_id' => 91005])->save();
    $user->assignRole('super-admin');
    $school = School::current();
    $other = School::factory()->create();
    $permissions = app(WorkspacePermissions::class);

    expect($permissions->forUser($user, $other)['administration.school-access'])->toBeFalse();
    $school->is_active = false;
    expect($permissions->forUser($user, $school)['administration.school-access'])->toBeFalse();
});

it('does not grant destination permissions without both a user and a tenant', function (): void {
    $permissions = app(WorkspacePermissions::class);
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('platform-admin');

    expect($permissions->forUser(null, School::current()))->toBe([])
        ->and($permissions->forUser($user, null))->toBe([])
        ->and($permissions->allowsHub([], 'accounting', 'reports'))->toBeFalse()
        ->and($permissions->allowsHub(['accounting.invoices' => true], 'unknown', 'reports'))->toBeFalse();
});

it('resolves all destination permissions without querying financial data', function (): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('payroll-officer');
    $user->load('roles');
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $permissions = app(WorkspacePermissions::class)->forUser($user, School::current());
        $dataQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => ! str_contains($query['query'], 'pas_permissions'));
        expect($dataQueries)->toBe([])
            ->and($permissions)->toHaveCount(38)
            ->and($permissions['payroll.tax-report'])->toBeTrue()
            ->and($permissions['accounting.tax-report'])->toBeTrue()
            ->and($permissions['administration.currencies'])->toBeFalse()
            ->and($permissions['accounting.bills'])->toBeTrue()
            ->and($permissions['accounting.invoices'])->toBeTrue()
            ->and($permissions['accounting.opening-balances'])->toBeFalse()
            ->and($permissions['accounting.payment-gateways'])->toBeFalse();
    } finally {
        DB::disableQueryLog();
    }
});
