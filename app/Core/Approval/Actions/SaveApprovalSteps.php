<?php

namespace App\Core\Approval\Actions;

use App\Core\Access\AccessControl;
use App\Core\Access\Models\Role;
use App\Core\Approval\ApprovalCatalog;
use App\Core\Approval\ApprovalType;
use App\Core\Approval\Models\ApprovalStep;
use App\Core\Audit\AuditTrail;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class SaveApprovalSteps
{
    public function __construct(
        private readonly ApprovalCatalog $catalog,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Requests that are already running keep the steps they started with.
     *
     * @param  list<int>  $roleIds  in the order in which they approve
     */
    public function handle(User $actor, ApprovalType $type, array $roleIds): void
    {
        if (! $this->access->allows($actor, 'settings.manage')) {
            throw new AuthorizationException;
        }

        if ($roleIds === []) {
            throw new BusinessRuleViolation('Setidaknya satu peran harus menyetujui.');
        }

        if (count($roleIds) !== count(array_unique($roleIds))) {
            throw new BusinessRuleViolation('Satu peran cukup menyetujui sekali.');
        }

        $roles = Role::query()->whereKey($roleIds)->get()->keyBy('id');

        foreach ($roleIds as $roleId) {
            $role = $roles[$roleId] ?? throw new BusinessRuleViolation('Salah satu peran sudah dihapus. Muat ulang halaman.');

            if (! $role->checkPermissionTo($type->permission)) {
                throw new BusinessRuleViolation("Peran {$role->label} belum memiliki izin untuk menyetujui {$type->label}.");
            }
        }

        $before = $this->catalog->steps($type)->pluck('label')->all();
        $after = array_map(fn (int $roleId): string => $roles[$roleId]->label, $roleIds);

        if ($before === $after) {
            return;
        }

        DB::transaction(function () use ($type, $roleIds, $before, $after): void {
            ApprovalStep::query()->where('document_type', $type->key)->delete();

            foreach ($roleIds as $index => $roleId) {
                ApprovalStep::query()->create(['document_type' => $type->key, 'position' => $index + 1, 'role_id' => $roleId]);
            }

            $this->audit->record('updated', 'approval_flow', null, $type->label, ['steps' => $before], ['steps' => $after]);
        });
    }
}
