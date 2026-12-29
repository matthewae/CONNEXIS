<?php

namespace App\Core\Catalog\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Projects\Models\Project;
use App\Core\Support\Concerns\TakesEffectOnDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An internal purchase price per base unit. It is never a price for a client.
 *
 * @property int $id
 * @property int $item_id
 * @property ?int $project_id
 * @property ?int $vendor_id
 * @property string $price
 * @property Carbon $effective_from
 * @property ?int $created_by
 * @property-read Item $item
 * @property-read ?Project $project
 * @property-read ?Vendor $vendor
 */
#[Fillable(['item_id', 'project_id', 'vendor_id', 'price', 'effective_from', 'created_by'])]
class ItemPrice extends Model
{
    use RecordsChanges, TakesEffectOnDate;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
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

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function auditLabel(): string
    {
        return Item::query()->findOrFail($this->item_id)->auditLabel();
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }

    public function auditVisibleWith(): string
    {
        return 'internal-prices.view';
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return [
            'project_id' => [Project::class, 'name'],
            'vendor_id' => [Vendor::class, 'name'],
        ];
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['item_id'];
    }
}
