<?php

namespace App\Core\ModuleRegistry\Middleware;

use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\ModuleRegistry\ModuleIsInactive;
use App\Core\ModuleRegistry\ModuleRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes the company pages of a module that is switched off for the whole company.
 */
class EnsureModuleIsEnabled
{
    public function __construct(
        private readonly ModuleActivation $activation,
        private readonly ModuleRegistry $registry,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $key): Response
    {
        if (! $this->activation->isEnabledForCompany($key)) {
            throw new ModuleIsInactive($this->registry->get($key)->name());
        }

        return $next($request);
    }
}
