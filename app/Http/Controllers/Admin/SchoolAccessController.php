<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Auth\UpdateSchoolRoleAssignment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSchoolAccessRequest;
use App\Models\Pas\School;
use App\Models\User;
use App\Policies\Pas\SchoolRoleAssignmentPolicy;
use App\Repositories\Contracts\SchoolAccessRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Multitenancy\Models\Tenant;

final class SchoolAccessController extends Controller
{
    public function index(Request $request, SchoolAccessRepositoryInterface $users, SchoolRoleAssignmentPolicy $policy): Response
    {
        $school = $this->currentSchool();
        $actor = $request->user();
        abort_unless($actor !== null && $policy->viewAny($actor, $school), 403);

        return Inertia::render('admin/school-access/index', [
            'school' => ['id' => $school->id, 'name' => $school->name],
            'users' => $users->usersForSchool((int) $school->id)->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames()->values()->all(),
                'eligible' => $user->getAttribute('eligible') === true,
                'school_admin' => $user->hasRole('super-admin'),
                'payroll_approver' => $user->hasRole('payroll-approver'),
            ]),
            'can' => [
                'assign_school_admins' => $policy->assign($actor, $school, 'super-admin'),
                'assign_payroll_approvers' => $policy->assign($actor, $school, 'payroll-approver'),
            ],
        ]);
    }

    public function update(UpdateSchoolAccessRequest $request, User $user, UpdateSchoolRoleAssignment $update): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 403);
        $update->execute($this->currentSchool(), $user, $request->string('role')->toString(), $request->boolean('enabled'), $actor);

        return back()->with('success', 'School access updated.');
    }

    private function currentSchool(): School
    {
        $school = Tenant::current();
        abort_unless($school instanceof School, 404);

        return $school;
    }
}
