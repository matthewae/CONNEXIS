<?php

namespace App\Core\Settings\Models;

use App\Core\Projects\Models\Project;
use App\Core\Support\Concerns\TakesEffectOnDate;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A value that applies from a date until the next one. A null value in a project means that the
 * project follows the company again.
 *
 * @property int $id
 * @property string $key
 * @property ?int $project_id
 * @property mixed $value
 * @property Carbon $effective_from
 * @property ?int $created_by
 * @property-read ?User $author
 */
#[Fillable(['key', 'project_id', 'value', 'effective_from', 'created_by'])]
class Setting extends Model
{
    use TakesEffectOnDate;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
            'effective_from' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
