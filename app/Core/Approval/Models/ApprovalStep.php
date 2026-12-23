<?php

namespace App\Core\Approval\Models;

use App\Core\Access\Models\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $document_type
 * @property int $position
 * @property int $role_id
 * @property-read Role $role
 */
#[Fillable(['document_type', 'position', 'role_id'])]
class ApprovalStep extends Model
{
    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
