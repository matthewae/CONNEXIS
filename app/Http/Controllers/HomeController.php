<?php

namespace App\Http\Controllers;

use App\Core\Access\AccessControl;
use App\Core\Approval\ApprovalAuthority;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectFollowUps;
use App\Core\Projects\ProjectTimeline;
use App\Core\System\ServerChecks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    private const TIMELINE_LIMIT = 8;

    private const WAITING_LIMIT = 5;

    /**
     * Show the schedule of running projects, documents that wait for the user, and incomplete project data.
     */
    public function __invoke(Request $request, AccessControl $access, ProjectFollowUps $followUps, ApprovalAuthority $approvals, ServerChecks $server): View
    {
        $user = $request->user();
        $open = $access->visibleProjects($user)->open()->with('client')->orderBy('starts_on')->orderBy('id')->get();

        return view('home', [
            'waitingLimit' => self::WAITING_LIMIT,
            'user' => $user,
            'canCreate' => $user->can('projects.manage'),
            'openCount' => $open->count(),
            'timeline' => ProjectTimeline::for($open->take(self::TIMELINE_LIMIT), today()),
            'serverProblems' => $user->can('system.manage') ? $server->urgent() : [],
            'waiting' => $approvals->waitingFor($user),
            'followUps' => $followUps->for($open->filter(fn (Project $project): bool => $user->can('projects.manage', $project))),
            'hasProjects' => $open->isNotEmpty() || $access->visibleProjects($user)->exists(),
        ]);
    }
}
