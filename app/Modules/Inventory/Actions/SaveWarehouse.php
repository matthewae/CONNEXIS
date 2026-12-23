<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Access\AccessControl;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class SaveWarehouse
{
    public function __construct(private readonly AccessControl $access) {}

    /**
     * @param  Project|null  $project  null for a central warehouse of the company
     */
    public function create(User $actor, ?Project $project, string $name): Warehouse
    {
        $this->ensureAllowed($actor, $project);
        $this->ensureUnused($project?->id, $name);

        return Warehouse::query()->create(['project_id' => $project?->id, 'name' => $name]);
    }

    /**
     * A warehouse can be closed only when it is empty, because closed warehouses accept no transactions.
     */
    public function update(User $actor, Warehouse $warehouse, string $name, bool $isActive): void
    {
        $this->ensureAllowed($actor, $warehouse->project);
        $this->ensureUnused($warehouse->project_id, $name, $warehouse->id);

        DB::transaction(function () use ($warehouse, $name, $isActive): void {
            if ($warehouse->is_active && ! $isActive && $warehouse->balances()->where('quantity', '>', 0)->lockForUpdate()->exists()) {
                throw new BusinessRuleViolation("{$warehouse->name} masih berisi barang. Pindahkan dulu barangnya sebelum menutup gudang.");
            }

            $warehouse->update(['name' => $name, 'is_active' => $isActive]);
        });
    }

    private function ensureAllowed(User $actor, ?Project $project): void
    {
        if (! $this->access->allows($actor, 'inventory.manage', $project)) {
            throw new AuthorizationException;
        }
    }

    private function ensureUnused(?int $projectId, string $name, ?int $exceptId = null): void
    {
        if (Warehouse::query()->where('project_id', $projectId)->where('name', $name)->whereKeyNot($exceptId)->exists()) {
            throw new BusinessRuleViolation("Sudah ada gudang bernama {$name}. Pakai nama lain.");
        }
    }
}
