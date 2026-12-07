<?php

declare(strict_types=1);

use App\Models\Pas\School;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('requires authentication before choosing a workspace', function (): void {
    $this->get(route('workspaces.index'))->assertRedirect(route('login'));
});

it('opens the workspace entry for any authenticated role without accessing financial data', function (string $role): void {
    $this->withoutVite();
    $user = User::factory()->withoutLmsMirror()->create();
    $user->syncRoles([$role]);

    $this->actingAs($user)->get(route('workspaces.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('workspaces/index', false)
        ->where('auth.user.id', $user->id)
        ->missing('kpis')->missing('recentRuns'));
})->with(['employee', 'payroll-approver', 'hr', 'accountant', 'auditor', 'super-admin']);

it('keeps an intended destination after authentication instead of choosing another workspace', function (): void {
    useLmsSqliteMirror();
    $user = User::factory()->create();
    $destination = route('admin.contacts.index', absolute: false);

    $this->withSession(['url.intended' => $destination])->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect($destination);

    $this->assertAuthenticated();
});

it('reopens the selected school through the workspace entry instead of a record from the previous school', function (): void {
    $user = User::factory()->withoutLmsMirror()->create(['lms_user_id' => null]);
    $user->syncRoles(['platform-admin']);
    $school = School::factory()->create(['is_active' => true]);

    $this->actingAs($user)->from('/admin/contacts/999')
        ->post(route('admin.schools.switch', $school))
        ->assertRedirect(route('workspaces.index'))
        ->assertSessionHas('current_school_id_override', $school->id);

    $this->from('/admin/invoices/999')
        ->post(route('admin.schools.switch.clear'))
        ->assertRedirect(route('workspaces.index'))
        ->assertSessionMissing('current_school_id_override');
});
