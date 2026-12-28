<?php

namespace App\Core\ModuleRegistry\Middleware;

use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\ModuleRegistry\ModuleIsInactive;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Projects\CurrentProject;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleIsActive
{
    public function __construct(
        private readonly ModuleActivation $activation,
        private readonly ModuleRegistry $registry,
        private readonly CurrentProject $currentProject,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $key): Response
    {
        $project = $this->currentProject->get();

        abort_if($project === null, 404);

        if (! $this->activation->isActive($key, $project)) {
            throw new ModuleIsInactive($this->registry->get($key)->name(), $project);
        }

        return $next($request);
    }
}
