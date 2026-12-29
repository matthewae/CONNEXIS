<?php

namespace App\Core\Projects\Models;

use App\Core\Access\AccessControl;
use App\Core\Access\Models\Role;
use App\Core\Audit\Concerns\RecordsChanges;
use App\Models\User;
use Database\Factories\ProjectMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One role held by one employee inside one project. An employee may hold several roles in a project.
 *
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property int $role_id
 * @property-read Project $project
 * @property-read User $user
 * @property-read Role $role
 */
#[Fillable(['project_id', 'user_id', 'role_id'])]
#[UseFactory(ProjectMemberFactory::class)]
class ProjectMember extends Model
{
    /** @use HasFactory<ProjectMemberFactory> */
    use HasFactory, RecordsChanges;

    protected static function booted(): void
    {
        $forget = fn () => app(AccessControl::class)->forgetMemberships();

        static::saved($forget);
        static::deleted($forget);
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function auditLabel(): string
    {
        return User::query()->whereKey($this->user_id)->value('name');
    }

    public function auditProjectId(): int
    {
        return $this->project_id;
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['role_id' => [Role::class, 'label']];
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'user_id'];
    }
}
