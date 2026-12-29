<?php

namespace App\Modules\Inventory\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Projects\Models\Project;
use App\Modules\Inventory\Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place where stock is kept. Without a project it is a central warehouse of the company.
 *
 * @property int $id
 * @property ?int $project_id
 * @property string $name
 * @property bool $is_active
 * @property-read ?Project $project
 */
#[Fillable(['project_id', 'name', 'is_active'])]
#[UseFactory(WarehouseFactory::class)]
class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<StockBalance, $this>
     */
    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function isCentral(): bool
    {
        return $this->project_id === null;
    }

    public function label(): string
    {
        return $this->isCentral() ? "{$this->name} (pusat)" : $this->name;
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id'];
    }
}
