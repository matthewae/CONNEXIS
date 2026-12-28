<?php

namespace App\Core\Projects\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use Database\Factories\ProjectFolderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Keeps projects that belong together in one place, for example a primary and a secondary school of the
 * same owner. It only orders the lists: rights, budgets, and reports stay with each project.
 *
 * @property int $id
 * @property string $name
 */
#[Fillable(['name'])]
#[UseFactory(ProjectFolderFactory::class)]
class ProjectFolder extends Model
{
    /** @use HasFactory<ProjectFolderFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    public function auditVisibleWith(): string
    {
        return 'projects.manage';
    }
}
