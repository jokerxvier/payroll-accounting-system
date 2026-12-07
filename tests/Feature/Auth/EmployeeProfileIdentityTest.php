<?php

declare(strict_types=1);

use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\School;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    useLmsSqliteMirror();
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('user_id');
    });
});

it('resolves employee ownership using the LMS id when payroll ids collide with another staff member', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['lms_user_id' => 50001])->save();
    DB::table('sm_staffs')->insert([
        ['id' => 71, 'user_id' => $user->id],
        ['id' => 72, 'user_id' => 50001],
    ]);
    $other = EmployeeProfile::factory()->create(['lms_staff_id' => 71]);
    $own = EmployeeProfile::factory()->create(['lms_staff_id' => 72]);

    expect($user->employeeProfile?->id)->toBe($own->id)->not->toBe($other->id);
});

it('never serves a cached employee profile after switching to another school', function (): void {
    $user = User::factory()->create();
    DB::table('sm_staffs')->insert(['id' => 73, 'user_id' => $user->getAttribute('lms_user_id')]);
    $own = EmployeeProfile::factory()->create(['lms_staff_id' => 73]);
    expect($user->employeeProfile?->id)->toBe($own->id);

    School::factory()->create()->makeCurrent();
    expect($user->employeeProfile)->toBeNull();
});

it('does not infer an employee profile for a payroll native user or an unbound LMS user', function (bool $native): void {
    $user = $native ? User::factory()->withoutLmsMirror()->create() : User::factory()->create(['school_id' => null]);
    DB::table('sm_staffs')->insert(['id' => 74, 'user_id' => $user->id]);
    EmployeeProfile::factory()->create(['lms_staff_id' => 74]);
    expect($user->employeeProfile)->toBeNull();
})->with([true, false]);
