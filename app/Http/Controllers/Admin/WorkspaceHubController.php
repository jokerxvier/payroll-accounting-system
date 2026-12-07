<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pas\School;
use App\Services\WorkspacePermissions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceHubController extends Controller
{
    public function show(Request $request, WorkspacePermissions $permissions, string $workspace, string $section): Response
    {
        abort_unless($permissions->hasHub($workspace, $section), 404);
        $school = School::current();
        abort_unless($school instanceof School, 404);
        abort_unless($permissions->allowsHub($permissions->forUser($request->user(), $school), $workspace, $section), 403);

        return Inertia::render('admin/workspaces/show', ['workspace' => $workspace, 'section' => $section]);
    }
}
