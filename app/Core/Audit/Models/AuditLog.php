<?php

namespace App\Core\Audit\Models;

use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One recorded change. Entries can be added and read, never changed or deleted.
 *
 * @property int $id
 * @property ?int $user_id
 * @property ?int $project_id
 * @property string $action
 * @property string $subject_type
 * @property ?int $subject_id
 * @property string $subject_label
 * @property ?array<string, mixed> $before
 * @property ?array<string, mixed> $after
 * @property ?string $note
 * @property ?string $visible_with permission a reader needs besides access to the history itself
 * @property ?string $ip_address
 * @property Carbon $created_at
 * @property-read ?User $user
 * @property-read ?Project $project
 */
#[Fillable(['user_id', 'project_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'before', 'after', 'note', 'visible_with', 'ip_address'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        $refuse = fn (): never => throw new LogicException('Audit entries cannot be changed or deleted.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
