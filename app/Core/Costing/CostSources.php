<?php

namespace App\Core\Costing;

use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;

/**
 * The modules that add costs to a project, in the order of the menu.
 */
final class CostSources
{
    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly ModuleActivation $modules,
    ) {}

    /**
     * Every installed module, because costs stay after a module is switched off.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->registry->all());
    }

    public function nameOf(string $module): string
    {
        return $this->registry->has($module) ? $this->registry->get($module)->name() : $module;
    }

    /**
     * @return array{name: string, unit: string}
     */
    public function labelOf(string $module, string $description, ?string $itemName, ?string $itemUnit): array
    {
        return $this->sourceOf($module)?->label($description) ?? ['name' => $itemName ?? $description, 'unit' => (string) $itemUnit];
    }

    /**
     * @param  list<string>  $modules
     * @return list<string>
     */
    public function timingsOf(array $modules): array
    {
        return array_values(array_filter(array_map(fn (string $module): ?string => $this->sourceOf($module)?->timing(), $modules)));
    }

    /**
     * What is still missing from the costs of a project. Switching off a module does not finish its work,
     * so that work is missing as well.
     *
     * @return list<string>
     */
    public function gaps(Project $project, ReportFilter $filter): array
    {
        $gaps = [];

        foreach ($this->keys() as $module) {
            $missing = $this->sourceOf($module)?->gaps($project, $filter) ?? [];

            if ($missing !== [] && ! $this->modules->isActive($module, $project)) {
                $missing[] = "Modul {$this->nameOf($module)} sedang dimatikan, jadi aktifkan dulu untuk menyelesaikannya.";
            }

            $gaps = [...$gaps, ...$missing];
        }

        return $gaps;
    }

    private function sourceOf(string $module): ?CostSource
    {
        $class = $this->registry->has($module) ? $this->registry->get($module)->costSource() : null;

        return $class === null ? null : app($class);
    }
}
