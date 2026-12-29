<?php

namespace App\Modules\Inventory\Queries;

use App\Core\Access\AccessControl;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which warehouses belong to the work of a user in a project. A central warehouse holds stock of the
 * whole company, so it is open only to people with a company role that covers stock.
 */
final class WarehouseAccess implements WarehouseDirectory
{
    public const DEFAULT_NAME = 'Gudang proyek';

    public function __construct(private readonly AccessControl $access) {}

    /**
     * Warehouses of the project, followed by the central ones when the user may see those.
     *
     * @param  string  $permission  inventory.view or inventory.manage
     * @return Collection<int, Warehouse>
     */
    public function visible(User $user, Project $project, string $permission = 'inventory.view'): Collection
    {
        if (! $this->access->allows($user, $permission, $project)) {
            return new Collection;
        }

        return Warehouse::query()
            ->where(fn (Builder $query) => $query
                ->whereBelongsTo($project)
                ->when($this->access->allows($user, $permission), fn (Builder $query) => $query->orWhereNull('project_id')))
            ->orderByRaw('CASE WHEN project_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('id')
            ->get();
    }

    /**
     * Warehouses to which this user may move goods, in any project.
     *
     * @return Collection<int, Warehouse>
     */
    public function destinations(User $user): Collection
    {
        $projectIds = $this->access->projectsAllowing($user, 'inventory.manage')->pluck('id');

        return Warehouse::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query
                ->whereIn('project_id', $projectIds)
                ->when($this->access->allows($user, 'inventory.manage'), fn (Builder $query) => $query->orWhereNull('project_id')))
            ->with('project')
            ->orderBy('project_id')
            ->orderBy('id')
            ->get();
    }

    public function options(User $user, Project $project): array
    {
        return $this->fillable($user, $project)->mapWithKeys(fn (Warehouse $warehouse): array => [$warehouse->id => $warehouse->label()])->all();
    }

    public function readable(User $user, Project $project): array
    {
        return $this->visible($user, $project)->mapWithKeys(fn (Warehouse $warehouse): array => [$warehouse->id => $warehouse->label()])->all();
    }

    public function ofProject(Project $project): array
    {
        return array_values(Warehouse::query()->whereBelongsTo($project)->orderBy('id')->pluck('id')->all());
    }

    public function resolve(User $user, Project $project, ?int $warehouseId): int
    {
        $warehouses = $this->fillable($user, $project);

        if ($warehouseId !== null) {
            return $warehouses->find($warehouseId)->id ?? throw new BusinessRuleViolation('Gudang ini tidak bisa dipakai lagi. Pilih gudang yang lain.');
        }

        return $warehouses->first(fn (Warehouse $warehouse): bool => ! $warehouse->isCentral())->id
            ?? Warehouse::query()->create(['project_id' => $project->id, 'name' => self::DEFAULT_NAME])->id;
    }

    public function name(int $warehouseId): string
    {
        return Warehouse::query()->findOrFail($warehouseId)->label();
    }

    /**
     * Active warehouses of the project, and central ones for people who manage those. A buyer in the
     * project may fill its warehouse without managing its stock.
     *
     * @return Collection<int, Warehouse>
     */
    private function fillable(User $user, Project $project): Collection
    {
        return Warehouse::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query
                ->whereBelongsTo($project)
                ->when($this->access->allows($user, 'inventory.manage'), fn (Builder $query) => $query->orWhereNull('project_id')))
            ->orderByRaw('CASE WHEN project_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('id')
            ->get();
    }
}
