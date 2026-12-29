<?php

namespace App\Modules\Equipment\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Core\Support\Concerns\TakesEffectOnDate;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\RateBasis;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What a project pays internally for using equipment that the company owns. It is never a price for a client.
 *
 * @property int $id
 * @property int $item_id
 * @property ?int $project_id
 * @property string $rate
 * @property RateBasis $rate_basis
 * @property Carbon $effective_from
 * @property int $created_by
 * @property-read Item $item
 * @property-read ?Project $project
 */
#[Fillable(['item_id', 'project_id', 'rate', 'rate_basis', 'effective_from', 'created_by'])]
class EquipmentRate extends Model
{
    use RecordsChanges, TakesEffectOnDate;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'rate_basis' => RateBasis::class,
            'effective_from' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('item')->item->auditLabel();
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }

    public function auditVisibleWith(): string
    {
        return EquipmentAccess::SEE_PRICES;
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['project_id' => [Project::class, 'name']];
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['item_id'];
    }
}
