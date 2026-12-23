<?php

namespace App\Core\Projects;

use App\Core\Access\AccessControl;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * The project the user is working in. The address of the page decides, never the session alone.
 */
final class CurrentProject
{
    private const SESSION_KEY = 'last_project_id';

    private ?Project $project = null;

    public function __construct(
        private readonly AccessControl $access,
        private readonly Session $session,
    ) {}

    /**
     * The project named in the address of the current page.
     */
    public function get(): ?Project
    {
        return $this->project;
    }

    public function set(Project $project): void
    {
        $this->project = $project;

        if ($this->session->get(self::SESSION_KEY) !== $project->id) {
            $this->session->put(self::SESSION_KEY, $project->id);
        }
    }

    /**
     * The project to display in the project switcher on pages that belong to no project.
     */
    public function orLastVisited(User $user): ?Project
    {
        if ($this->project !== null) {
            return $this->project;
        }

        $id = $this->session->get(self::SESSION_KEY);

        return $id === null ? null : $this->access->visibleProjects($user)->find($id);
    }
}
