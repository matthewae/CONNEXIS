<?php

namespace App\Core\Approval\Models;

use App\Core\Approval\ApprovalStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One decision, or the withdrawal, of a request.
 *
 * @property int $id
 * @property int $approval_request_id
 * @property int $step
 * @property ApprovalStatus $decision
 * @property int $user_id
 * @property ?string $note
 * @property Carbon $created_at
 * @property-read User $user
 */
#[Fillable(['step', 'decision', 'user_id', 'note'])]
class ApprovalAction extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decision' => ApprovalStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
