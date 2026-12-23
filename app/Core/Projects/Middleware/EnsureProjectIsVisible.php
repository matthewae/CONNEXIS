<?php

namespace App\Core\Projects\Middleware;

use App\Core\Access\AccessControl;
use App\Core\Projects\CurrentProject;
use App\Core\Projects\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 for a project the user may not see, so that its existence is not revealed.
 */
class EnsureProjectIsVisible
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly CurrentProject $currentProject,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');

        abort_unless($project instanceof Project && $this->access->allows($request->user(), 'projects.view', $project), 404);

        $this->currentProject->set($project);

        return $next($request);
    }
}
