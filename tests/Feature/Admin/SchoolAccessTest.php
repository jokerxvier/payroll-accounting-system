<?php

declare(strict_types=1);

use App\Actions\Auth\UpdateSchoolRoleAssignment;
use App\Listeners\AssignPayrollRoleOnLogin;
use App\Models\Lms\User as LmsUser;
use App\Models\Pas\AuditLog;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Models\Pas\SchoolRoleAssignment;
use App\Models\User;
use App\Services\Auth\UpsertPasUserFromLms;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    useLmsSqliteMirror();
    $this->withoutVite();
    $this->school = School::query()->where('slug', 'default')->firstOrFail();
    $this->platform = User::factory()->withoutLmsMirror()->create();
    $this->platform->assignRole('platform-admin');
    $this->admin = User::factory()->withLmsRole(1)->create();
    $this->admin->assignRole('super-admin');
    $this->employee = User::factory()->create();
    $this->employee->assignRole('employee');
});

it('lists only registered users in the current school and excludes platform accounts', function (): void {
    $other = School::factory()->create();
    User::factory()->create(['school_id' => $other->id]);

    $this->actingAs($this->platform)->get(route('admin.school-access.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/school-access/index')
        ->where('school.id', $this->school->id)
        ->has('users', 2)
        ->where('can.assign_school_admins', true)
        ->where('can.assign_payroll_approvers', true));

    $this->actingAs($this->admin)->get(route('admin.school-access.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('can.assign_school_admins', false)
        ->where('can.assign_payroll_approvers', true));
});

it('allows platform admins to grant school administration with a scoped audit', function (): void {
    $this->actingAs($this->platform)->patch(route('admin.school-access.update', $this->employee), [
        'school_id' => $this->school->id, 'role' => 'super-admin', 'enabled' => true,
    ])->assertRedirect();

    expect($this->employee->fresh()->hasRole('super-admin'))->toBeTrue();
    $assignment = SchoolRoleAssignment::query()->firstOrFail();
    expect($assignment->user_id)->toBe($this->employee->id)
        ->and($assignment->school_id)->toBe($this->school->id)
        ->and($assignment->assigned_by_user_id)->toBe($this->platform->id);
    expect(AuditLog::query()->where('auditable_type', SchoolRoleAssignment::class)
        ->where('actor_id', $this->platform->id)->where('school_id', $this->school->id)->count())->toBe(1);
});

it('allows school admins to assign and revoke approvers without changing baseline roles or payroll history', function (): void {
    $run = PayrollRun::factory()->create(['status' => PayrollRun::STATUS_POSTED]);
    $before = $run->fresh()->getAttributes();
    foreach ([true, false] as $enabled) {
        $this->actingAs($this->admin)->patch(route('admin.school-access.update', $this->employee), [
            'school_id' => $this->school->id, 'role' => 'payroll-approver', 'enabled' => $enabled,
        ])->assertRedirect();
        expect($this->employee->fresh()->hasRole('payroll-approver'))->toBe($enabled)
            ->and($this->employee->fresh()->hasRole('employee'))->toBeTrue();
    }
    expect($run->fresh()->getAttributes())->toBe($before);
    expect(AuditLog::query()->where('auditable_type', SchoolRoleAssignment::class)->count())->toBe(2);
});

it('does not let school administrators appoint administrators or platform administrators', function (string $role): void {
    $response = $this->actingAs($this->admin)->patch(route('admin.school-access.update', $this->employee), [
        'school_id' => $this->school->id, 'role' => $role, 'enabled' => true,
    ]);
    if ($role === 'platform-admin') {
        $response->assertSessionHasErrors('role');
    } else {
        $response->assertForbidden();
    }
    expect(SchoolRoleAssignment::query()->count())->toBe(0);
})->with(['super-admin', 'platform-admin']);

it('denies role management to staff and approvers', function (string $role): void {
    $this->employee->syncRoles([$role]);
    $this->actingAs($this->employee)->get(route('admin.school-access.index'))->assertForbidden();
    $this->patch(route('admin.school-access.update', $this->employee), [
        'school_id' => $this->school->id, 'role' => 'payroll-approver', 'enabled' => true,
    ])->assertForbidden();
})->with(['employee', 'payroll-officer', 'payroll-approver', 'hr', 'accountant', 'auditor']);

it('denies cross school assignments even for platform administrators and ignores forged fields', function (): void {
    $other = School::factory()->create();
    $target = User::factory()->create(['school_id' => $other->id]);
    foreach ([$this->platform, $this->admin] as $actor) {
        $this->actingAs($actor)->patch(route('admin.school-access.update', $target), [
            'school_id' => $this->school->id, 'role' => 'payroll-approver', 'enabled' => true,
        ])->assertForbidden();
    }
    $this->actingAs($this->admin)->patch(route('admin.school-access.update', $this->employee), [
        'school_id' => $this->school->id, 'role' => 'payroll-approver', 'enabled' => true,
        'roles' => ['platform-admin'], 'assigned_by_user_id' => $this->platform->id,
    ])->assertRedirect();
    expect($target->fresh()->getRoleNames())->toBeEmpty()
        ->and($this->employee->fresh()->hasRole('platform-admin'))->toBeFalse()
        ->and(SchoolRoleAssignment::query()->firstOrFail()->assigned_by_user_id)->toBe($this->admin->id);
});

it('rejects stale school tabs and platform account targets', function (): void {
    $this->actingAs($this->platform)->patch(route('admin.school-access.update', $this->employee), [
        'school_id' => 999999, 'role' => 'super-admin', 'enabled' => true,
    ])->assertSessionHasErrors('school_id');
    $this->patch(route('admin.school-access.update', $this->platform), [
        'school_id' => $this->school->id, 'role' => 'super-admin', 'enabled' => true,
    ])->assertForbidden();
});

it('preserves explicit school admin grants across repeated LMS logins', function (): void {
    app(UpdateSchoolRoleAssignment::class)->execute($this->school, $this->employee, 'super-admin', true, $this->platform);
    foreach (range(1, 2) as $attempt) {
        app(AssignPayrollRoleOnLogin::class)->handle(new Login('web', $this->employee, false));
        expect($this->employee->fresh()->hasRole('super-admin'))->toBeTrue();
    }
});

it('preserves explicit approver grants and administrator revocations across LMS logins', function (): void {
    $assign = app(UpdateSchoolRoleAssignment::class);
    $assign->execute($this->school, $this->admin, 'payroll-approver', true, $this->platform);
    $assign->execute($this->school, $this->admin, 'super-admin', false, $this->platform);
    app(AssignPayrollRoleOnLogin::class)->handle(new Login('web', $this->admin, false));
    expect($this->admin->fresh()->hasRole('super-admin'))->toBeFalse()
        ->and($this->admin->fresh()->hasRole('payroll-approver'))->toBeTrue();

    $assign->execute($this->school, $this->admin, 'payroll-approver', false, $this->platform);
    app(AssignPayrollRoleOnLogin::class)->handle(new Login('web', $this->admin, false));
    expect($this->admin->fresh()->getRoleNames()->all())->toBe(['employee']);
});

it('retains unmodified LMS baseline mapping and rejects cached administrator authority after revocation', function (): void {
    app(AssignPayrollRoleOnLogin::class)->handle(new Login('web', $this->admin, false));
    expect($this->admin->hasRole('super-admin'))->toBeTrue();
    app(UpdateSchoolRoleAssignment::class)->execute($this->school, $this->admin, 'super-admin', false, $this->platform);
    expect(fn () => app(UpdateSchoolRoleAssignment::class)->execute($this->school, $this->employee, 'payroll-approver', true, $this->admin))
        ->toThrow(AuthorizationException::class);
});

it('does not grant explicitly assigned roles to a user no longer in the employee allowlist', function (): void {
    app(UpdateSchoolRoleAssignment::class)->execute($this->school, $this->employee, 'payroll-approver', true, $this->admin);
    DB::table('users')->where('id', $this->employee->getAttribute('lms_user_id'))->update(['role_id' => 3]);
    app(AssignPayrollRoleOnLogin::class)->handle(new Login('web', $this->employee, false));
    expect($this->employee->fresh()->getRoleNames())->toBeEmpty();
});

it('never moves an existing school or native identity when LMS emails collide', function (bool $native): void {
    $owner = $native ? $this->platform : $this->admin;
    $original = $owner->fresh()->getAttributes();
    $other = School::factory()->create();
    $other->makeCurrent();
    $lms = new LmsUser(['email' => $owner->email, 'full_name' => 'Other person', 'password' => 'new-hash']);
    $lms->id = $native ? 92834 : $owner->getAttribute('lms_user_id');
    expect(fn () => app(UpsertPasUserFromLms::class)($lms))->toThrow(ValidationException::class);
    expect($owner->fresh()->getAttributes())->toBe($original);
})->with([false, true]);

it('denies requests for LMS identities with missing or inactive school membership', function (bool $inactive): void {
    if ($inactive) {
        $this->school->update(['is_active' => false]);
    } else {
        $this->admin->forceFill(['school_id' => null])->save();
    }
    $this->actingAs($this->admin)->get(route('admin.school-access.index'))->assertForbidden();
})->with([false, true]);

it('rejects grants for missing LMS identities and nonstaff accounts', function (?int $roleId): void {
    if ($roleId === null) {
        DB::table('users')->where('id', $this->employee->getAttribute('lms_user_id'))->delete();
    } else {
        DB::table('users')->where('id', $this->employee->getAttribute('lms_user_id'))->update(['role_id' => $roleId]);
    }
    $this->actingAs($this->platform)->patch(route('admin.school-access.update', $this->employee), [
        'school_id' => $this->school->id, 'role' => 'super-admin', 'enabled' => true,
    ])->assertSessionHasErrors('role');
    expect(SchoolRoleAssignment::query()->count())->toBe(0)
        ->and($this->employee->fresh()->hasRole('super-admin'))->toBeFalse();
})->with([null, 2, 3]);

it('does not treat an LMS user with an accidental platform role as a platform administrator', function (): void {
    $this->employee->assignRole('platform-admin');
    $this->actingAs($this->employee)->get(route('admin.school-access.index'))->assertForbidden();
    $this->patch(route('admin.school-access.update', $this->admin), [
        'school_id' => $this->school->id, 'role' => 'super-admin', 'enabled' => false,
    ])->assertForbidden();
});

it('keeps former staff with managed roles visible for revocation', function (): void {
    app(UpdateSchoolRoleAssignment::class)->execute($this->school, $this->employee, 'payroll-approver', true, $this->admin);
    DB::table('users')->where('id', $this->employee->getAttribute('lms_user_id'))->update(['role_id' => 3]);
    $this->actingAs($this->admin)->get(route('admin.school-access.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('users', function ($users): bool {
            $row = collect($users)->firstWhere('id', $this->employee->id);

            return $row !== null && $row['eligible'] === false && $row['payroll_approver'] === true;
        }));
    $this->patch(route('admin.school-access.update', $this->employee), [
        'school_id' => $this->school->id, 'role' => 'payroll-approver', 'enabled' => false,
    ])->assertRedirect();
    expect($this->employee->fresh()->hasRole('payroll-approver'))->toBeFalse();
});

it('preserves assignments through the full login flow without changing payroll identity', function (): void {
    app(UpdateSchoolRoleAssignment::class)->execute($this->school, $this->employee, 'super-admin', true, $this->platform);
    $id = $this->employee->id;
    foreach (range(1, 2) as $attempt) {
        $this->post(route('login.store'), ['email' => $this->employee->email, 'password' => 'password'])
            ->assertRedirect(route('workspaces.index', absolute: false));
        $this->assertAuthenticatedAs($this->employee);
        expect($this->employee->fresh()->hasRole('super-admin'))->toBeTrue()
            ->and(auth()->id())->toBe($id);
        $this->post(route('logout'));
    }
});
