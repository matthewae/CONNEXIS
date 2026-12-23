<?php

namespace App\Http\Controllers;

use App\Core\Access\AccessControl;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectFollowUps;
use App\Core\Projects\ProjectTimeline;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    private const TIMELINE_LIMIT = 8;

    /**
     * Show the schedule of running projects and the project data that still needs attention.
     */
    public function __invoke(Request $request, AccessControl $access, ProjectFollowUps $followUps): View
    {
        $user = $request->user();
        $open = $access->visibleProjects($user)->open()->with('client')->orderBy('starts_on')->orderBy('id')->get();

        return view('home', [
            'user' => $user,
            'canCreate' => $user->can('projects.manage'),
            'openCount' => $open->count(),
            'timeline' => ProjectTimeline::for($open->take(self::TIMELINE_LIMIT), today()),
            'followUps' => $followUps->for($open->filter(fn (Project $project): bool => $user->can('projects.manage', $project))),
            'hasProjects' => $open->isNotEmpty() || $access->visibleProjects($user)->exists(),
        ]);
    }
}
