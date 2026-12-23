<?php

namespace App\Core\Access\Actions;

use App\Core\Access\Models\Role;
use App\Core\Access\PermissionCatalog;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SaveRole
{
    public function __construct(private readonly PermissionCatalog $catalog) {}

    /**
     * @param  array{label: string, description?: ?string}  $data
     * @param  list<string>  $permissions
     */
    public function handle(User $actor, ?Role $role, array $data, array $permissions): Role
    {
        if (! $actor->isSuperAdministrator()) {
            throw new AuthorizationException;
        }

        if ($role?->isSuperAdministrator()) {
            throw new BusinessRuleViolation('Izin Super Administrator selalu lengkap dan tidak bisa diubah.');
        }

        return DB::transaction(function () use ($role, $data, $permissions): Role {
            $role ??= new Role(['name' => $this->uniqueName($data['label']), 'guard_name' => 'web']);
            $role->fill(['label' => $data['label'], 'description' => $data['description'] ?? null])->save();

            $before = $role->permissions()->pluck('name')->sort()->values()->all();
            $after = collect($this->catalog->normalize($permissions))->sort()->values()->all();

            if ($before !== $after) {
                $role->syncPermissions($after);
                $role->recordAudit('permissions_changed', after: array_filter([
                    'permissions_added' => array_map($this->catalog->label(...), array_values(array_diff($after, $before))),
                    'permissions_removed' => array_map($this->catalog->label(...), array_values(array_diff($before, $after))),
                ]));
            }

            return $role;
        });
    }

    private function uniqueName(string $label): string
    {
        $base = Str::slug($label) ?: 'peran';
        $name = $base;
        $number = 2;

        while (Role::query()->where('name', $name)->exists()) {
            $name = $base.'-'.$number++;
        }

        return $name;
    }
}
