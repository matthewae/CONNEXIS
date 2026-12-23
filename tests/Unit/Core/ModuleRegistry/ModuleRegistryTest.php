<?php

namespace Tests\Unit\Core\ModuleRegistry;

use App\Core\ModuleRegistry\ModuleDefinition;
use App\Core\ModuleRegistry\ModuleRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ModuleRegistryTest extends TestCase
{
    public function test_lists_direct_and_indirect_dependencies(): void
    {
        $registry = new ModuleRegistry([
            $this->module('material', ['procurement']),
            $this->module('procurement', ['inventory'], supporting: true),
            $this->module('inventory', supporting: true),
        ]);

        $this->assertEqualsCanonicalizing(['procurement', 'inventory'], $registry->dependenciesOf('material'));
        $this->assertSame([], $registry->dependenciesOf('inventory'));
    }

    public function test_separates_business_modules_from_supporting_modules(): void
    {
        $registry = new ModuleRegistry([
            $this->module('material', ['inventory']),
            $this->module('inventory', supporting: true),
        ]);

        $this->assertSame(['material'], array_keys($registry->business()));
    }

    public function test_rejects_two_modules_with_the_same_key(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('material');

        new ModuleRegistry([$this->module('material'), $this->module('material')]);
    }

    public function test_rejects_a_dependency_that_is_not_installed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('inventory');

        new ModuleRegistry([$this->module('material', ['inventory'])]);
    }

    public function test_rejects_modules_that_depend_on_each_other(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('circular');

        new ModuleRegistry([$this->module('a', ['b']), $this->module('b', ['a'])]);
    }

    /**
     * @param  list<string>  $dependencies
     */
    private function module(string $key, array $dependencies = [], bool $supporting = false): ModuleDefinition
    {
        return new class($key, $dependencies, $supporting) extends ModuleDefinition
        {
            /**
             * @param  list<string>  $dependencies
             */
            public function __construct(private string $key, private array $dependencies, private bool $supporting) {}

            public function key(): string
            {
                return $this->key;
            }

            public function name(): string
            {
                return ucfirst($this->key);
            }

            public function description(): string
            {
                return '';
            }

            public function dependencies(): array
            {
                return $this->dependencies;
            }

            public function isSupporting(): bool
            {
                return $this->supporting;
            }
        };
    }
}
