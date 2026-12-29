<?php

namespace App\Core\Access\Models;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Projects\Models\ProjectMember;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property int $id
 * @property string $label
 * @property ?string $description
 * @property bool $is_company_only
 * @property bool $is_system
 */
class Role extends SpatieRole
{
    use RecordsChanges;

    protected $guarded = [];

    protected $fillable = ['name', 'guard_name', 'label', 'description', 'is_company_only', 'is_system'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_company_only' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public static function fromDefault(DefaultRole $role): self
    {
        return self::query()->where('name', $role->value)->firstOrFail();
    }

    public function isSuperAdministrator(): bool
    {
        return $this->name === DefaultRole::SuperAdministrator->value;
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function projectMembers(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function assignableToProjects(Builder $query): void
    {
        $query->where('is_company_only', false);
    }

    public function auditLabel(): string
    {
        return $this->label;
    }

    public function auditVisibleWith(): string
    {
        return 'roles.view';
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['name', 'guard_name', 'is_company_only', 'is_system'];
    }
}
