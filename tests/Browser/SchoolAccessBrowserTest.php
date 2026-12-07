<?php

declare(strict_types=1);

use App\Models\Pas\School;
use App\Models\User;

beforeEach(function (): void {
    useLmsSqliteMirror();
});

it('lets a platform administrator assign and revoke school administrators on screen', function (): void {
    $operator = User::factory()->withoutLmsMirror()->create();
    $operator->assignRole('platform-admin');
    $member = User::factory()->create(['name' => 'Alex Rivera', 'email' => 'alex@example.test']);
    $member->assignRole('employee');
    $otherSchool = School::factory()->create();
    User::factory()->create(['name' => 'Outside School User', 'school_id' => $otherSchool->id]);
    $this->actingAs($operator);

    $page = visit('/admin/school-access');
    $page->assertSee('School access')
        ->assertSee('Alex Rivera')
        ->assertDontSee('Outside School User')
        ->click('[aria-label="Assign school admin to Alex Rivera"]')
        ->assertSee('Alex Rivera assigned as school admin.')
        ->assertNoJavaScriptErrors();

    expect($member->fresh()->hasRole('super-admin'))->toBeTrue();
    $page->screenshot(filename: 'school-access-platform');
    $page->click('[aria-label="Revoke school admin from Alex Rivera"]')
        ->assertSee('School admin access revoked for Alex Rivera.');

    expect($member->fresh()->hasRole('super-admin'))->toBeFalse();
    expect($member->fresh()->hasRole('employee'))->toBeTrue();
});

it('lets a school administrator assign approvers without administrator controls', function (): void {
    $administrator = User::factory()->create(['name' => 'School Administrator']);
    $administrator->assignRole('super-admin');
    $member = User::factory()->create(['name' => 'Sam Morgan', 'email' => 'sam@example.test']);
    $member->assignRole('employee');
    $otherSchool = School::factory()->create();
    User::factory()->create(['name' => 'Outside School User', 'school_id' => $otherSchool->id]);
    $this->actingAs($administrator);

    $page = visit('/admin/school-access');
    $page->assertSee('Sam Morgan')
        ->assertDontSee('Outside School User')
        ->assertNotPresent('[aria-label="Assign school admin to Sam Morgan"]')
        ->click('[aria-label="Assign payroll approver to Sam Morgan"]')
        ->assertSee('Sam Morgan assigned as payroll approver.')
        ->assertNoJavaScriptErrors();

    expect($member->fresh()->hasRole('payroll-approver'))->toBeTrue();
    expect($member->fresh()->hasRole('super-admin'))->toBeFalse();
    $page->screenshot(filename: 'school-access-school-admin');
    $page->click('[aria-label="Revoke payroll approver from Sam Morgan"]')
        ->assertSee('Payroll approver access revoked for Sam Morgan.');
    expect($member->fresh()->hasRole('payroll-approver'))->toBeFalse();
});
