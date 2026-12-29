<?php

namespace App\Core\Costing\Models;

use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What something cost the company in a project. Entries are only added: a correction is a new entry
 * with negative amounts. Client prices live in another table, so that no query for a client can reach
 * these amounts by accident.
 *
 * @property int $id
 * @property int $project_id
 * @property string $module
 * @property string $source_type
 * @property int $source_id
 * @property ?int $item_id
 * @property string $description
 * @property Carbon $occurred_on
 * @property string $quantity in the base unit of the item, negative when it takes back an earlier entry
 * @property string $unit_cost
 * @property string $total_cost
 * @property bool $is_chargeable false for costs that the company carries itself, such as lost stock
 * @property ?int $reverses_id the entry of which this one takes back all or a part
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read ?Item $item
 * @property-read ?CostEntry $reversed
 */
#[Fillable([
    'project_id', 'module', 'source_type', 'source_id', 'item_id', 'description', 'occurred_on',
    'quantity', 'unit_cost', 'total_cost', 'is_chargeable', 'reverses_id', 'created_by',
])]
class CostEntry extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'total_cost' => 'decimal:2',
            'is_chargeable' => 'boolean',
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
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reversed(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }
}
