<?php

namespace App\Core\ModuleRegistry;

use App\Core\Projects\Models\Project;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A page of a module that is switched off, for the whole company or in the project. Only people who may
 * open the project get this far, so the page may name the module.
 */
final class ModuleIsInactive extends NotFoundHttpException
{
    public function __construct(
        public readonly string $module,
        public readonly ?Project $project = null,
    ) {
        parent::__construct("Module [{$module}] is switched off.");
    }
}
