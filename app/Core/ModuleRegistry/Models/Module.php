<?php

namespace App\Core\ModuleRegistry\Models;

use App\Core\Projects\Models\Project;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Company-wide state of an installed module. A module without a record is enabled.
 *
 * @property int $id
 * @property string $key
 * @property bool $is_enabled
 */
#[Fillable(['key', 'is_enabled'])]
class Module extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_enabled' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    /**
     * Projects that use the module.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_modules')->withTimestamps();
    }
}
