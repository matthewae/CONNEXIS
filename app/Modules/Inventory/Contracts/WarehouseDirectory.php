<?php

namespace App\Modules\Inventory\Contracts;

use App\Core\Projects\Models\Project;
use App\Models\User;

/**
 * Tells other modules where goods of a project can be stored.
 */
interface WarehouseDirectory
{
    /**
     * Warehouses that this user may fill for this project.
     *
     * @return array<int, string> names per id, empty when the project has no warehouse yet
     */
    public function options(User $user, Project $project): array;

    /**
     * Check the choice of a user. Without a choice it is the first warehouse of the project, which is
     * created when the project has none. Call it inside a transaction.
     */
    public function resolve(User $user, Project $project, ?int $warehouseId): int;

    /**
     * Warehouses whose stock this user may read from this project, also closed ones.
     *
     * @return array<int, string> names per id
     */
    public function readable(User $user, Project $project): array;

    /**
     * @return list<int> warehouses of the project itself, without the central ones
     */
    public function ofProject(Project $project): array;

    public function name(int $warehouseId): string;
}
