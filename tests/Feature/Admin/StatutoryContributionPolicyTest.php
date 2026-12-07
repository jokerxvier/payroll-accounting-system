<?php

declare(strict_types=1);

use App\Models\Pas\StatutoryContribution;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Existing payroll roles retain reads; native platform administrators alone
 * change shared rates. Endpoint tests also enforce historical-row immutability.
 */

function policyAuthAs(string $role): User
{
    $user = User::factory()->create();
    $user->syncRoles([$role]);

    return $user;
}

function editableContribution(): StatutoryContribution
{
    return StatutoryContribution::factory()->sss()->create([
        'effective_from' => CarbonImmutable::now()->addDays(7)->toDateString(),
        'effective_to' => null,
        'voided_at' => null,
    ]);
}

it('retains super-admin reads while denying shared-rate changes', function () {
    $user = policyAuthAs('super-admin');
    $row = editableContribution();

    expect($user->can('viewAny', StatutoryContribution::class))->toBeTrue()
        ->and($user->can('view', $row))->toBeTrue()
        ->and($user->can('create', StatutoryContribution::class))->toBeFalse()
        ->and($user->can('update', $row))->toBeFalse()
        ->and($user->can('void', $row))->toBeFalse();
});

it('denies update and void on a past-dated row even for super-admin', function () {
    $user = policyAuthAs('super-admin');
    $row = StatutoryContribution::factory()->sss()->create([
        'effective_from' => '2020-01-01',
        'effective_to' => null,
        'voided_at' => null,
    ]);

    expect($user->can('view', $row))->toBeTrue()
        ->and($user->can('update', $row))->toBeFalse()
        ->and($user->can('void', $row))->toBeFalse();
});

it('denies update and void on a superseded row even for super-admin', function () {
    $user = policyAuthAs('super-admin');
    $row = StatutoryContribution::factory()->sss()->create([
        'effective_from' => CarbonImmutable::now()->addDays(7)->toDateString(),
        'effective_to' => CarbonImmutable::now()->addYears(1)->toDateString(),
        'voided_at' => null,
    ]);

    expect($user->can('update', $row))->toBeFalse()
        ->and($user->can('void', $row))->toBeFalse();
});

it('denies update and void on a voided row even for super-admin', function () {
    $user = policyAuthAs('super-admin');
    $row = StatutoryContribution::factory()->sss()->create([
        'effective_from' => CarbonImmutable::now()->addDays(7)->toDateString(),
        'effective_to' => null,
        'voided_at' => CarbonImmutable::now(),
    ]);

    expect($user->can('update', $row))->toBeFalse()
        ->and($user->can('void', $row))->toBeFalse();
});

it('retains payroll-officer and hr reads while denying shared-rate changes', function (string $role) {
    $user = policyAuthAs($role);
    $row = editableContribution();

    expect($user->can('viewAny', StatutoryContribution::class))->toBeTrue()
        ->and($user->can('view', $row))->toBeTrue()
        ->and($user->can('create', StatutoryContribution::class))->toBeFalse()
        ->and($user->can('update', $row))->toBeFalse()
        ->and($user->can('void', $row))->toBeFalse();
})->with([
    'payroll-officer',
    'hr',
]);

it('denies every action for auditor and employee', function (string $role) {
    $user = policyAuthAs($role);
    $row = editableContribution();

    expect($user->can('viewAny', StatutoryContribution::class))->toBeFalse()
        ->and($user->can('view', $row))->toBeFalse()
        ->and($user->can('create', StatutoryContribution::class))->toBeFalse()
        ->and($user->can('update', $row))->toBeFalse()
        ->and($user->can('void', $row))->toBeFalse();
})->with([
    'auditor',
    'employee',
]);

it('permits shared-rate changes for native platform administrators only', function (): void {
    $native = User::factory()->withoutLmsMirror()->create()->refresh();
    $native->assignRole('platform-admin');
    $lms = policyAuthAs('platform-admin');
    $row = editableContribution();
    expect($native->can('create', StatutoryContribution::class))->toBeTrue()
        ->and($native->can('update', $row))->toBeTrue()
        ->and($native->can('void', $row))->toBeTrue()
        ->and($lms->can('create', StatutoryContribution::class))->toBeFalse()
        ->and($lms->can('update', $row))->toBeFalse();
});
