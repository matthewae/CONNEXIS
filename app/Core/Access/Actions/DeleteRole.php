<?php

namespace App\Core\Access\Actions;

use App\Core\Access\Models\Role;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Approval\Models\ApprovalStep;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class DeleteRole
{
    public function handle(User $actor, Role $role): void
    {
        if (! $actor->isSuperAdministrator()) {
            throw new AuthorizationException;
        }

        if ($role->is_system) {
            throw new BusinessRuleViolation('Peran bawaan tidak bisa dihapus. Anda tetap bisa mengubah izinnya.');
        }

        if ($role->users()->exists() || $role->projectMembers()->exists()) {
            throw new BusinessRuleViolation('Peran ini masih dipakai. Pindahkan penggunanya ke peran lain dulu.');
        }

        if (ApprovalStep::query()->where('role_id', $role->id)->exists() || ApprovalRequest::query()->where('current_role_id', $role->id)->exists()) {
            throw new BusinessRuleViolation('Peran ini masih menjadi penyetuju dokumen. Ganti penyetujunya di Pengaturan, bagian Persetujuan.');
        }

        $role->delete();
    }
}
