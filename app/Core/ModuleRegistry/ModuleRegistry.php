<?php

namespace App\Core\ModuleRegistry;

use InvalidArgumentException;

/**
 * The modules installed in this version. Whether a module is active is decided by ModuleActivation.
 */
final class ModuleRegistry
{
    /** @var array<string, ModuleDefinition> */
    private array $modules = [];

    /**
     * @param  iterable<ModuleDefinition>  $modules
     */
    public function __construct(iterable $modules)
    {
        foreach ($modules as $module) {
            if (isset($this->modules[$module->key()])) {
                throw new InvalidArgumentException("Two modules use the key [{$module->key()}].");
            }

            $this->modules[$module->key()] = $module;
        }

        foreach (array_keys($this->modules) as $key) {
            $this->collectDependencies($key, [$key]);
        }
    }

    /**
     * @return array<string, ModuleDefinition>
     */
    public function all(): array
    {
        return $this->modules;
    }

    /**
     * Modules that can be switched on and off.
     *
     * @return array<string, ModuleDefinition>
     */
    public function business(): array
    {
        return array_filter($this->modules, fn (ModuleDefinition $module): bool => ! $module->isSupporting());
    }

    public function has(string $key): bool
    {
        return isset($this->modules[$key]);
    }

    public function get(string $key): ModuleDefinition
    {
        return $this->modules[$key] ?? throw new InvalidArgumentException("Module [{$key}] is not installed.");
    }

    /**
     * Direct and indirect dependencies.
     *
     * @return list<string>
     */
    public function dependenciesOf(string $key): array
    {
        return array_values(array_unique($this->collectDependencies($key, [$key])));
    }

    /**
     * @param  non-empty-list<string>  $trail
     * @return list<string>
     */
    private function collectDependencies(string $key, array $trail): array
    {
        $found = [];

        foreach ($this->get($key)->dependencies() as $dependency) {
            if (in_array($dependency, $trail, true)) {
                throw new InvalidArgumentException('Modules have a circular dependency: '.implode(' > ', [...$trail, $dependency]).'.');
            }

            $found = [...$found, $dependency, ...$this->collectDependencies($dependency, [...$trail, $dependency])];
        }

        return $found;
    }
}
