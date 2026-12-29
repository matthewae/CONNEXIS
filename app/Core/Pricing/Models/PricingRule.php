<?php

namespace App\Core\Pricing\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Models\Project;
use App\Core\Support\Concerns\TakesEffectOnDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The company's margin. A rule without a method ends the previous one, so that the broader rule applies again.
 *
 * Reports for clients must never load this model.
 *
 * @property int $id
 * @property ?int $project_id
 * @property ?string $module
 * @property ?int $item_category_id
 * @property ?int $item_id
 * @property ?PricingMethod $method
 * @property ?string $value
 * @property Carbon $effective_from
 * @property ?int $created_by
 * @property-read ?Project $project
 * @property-read ?Item $item
 * @property-read ?ItemCategory $category
 */
#[Fillable(['project_id', 'module', 'item_category_id', 'item_id', 'method', 'value', 'effective_from', 'created_by'])]
class PricingRule extends Model
{
    use RecordsChanges, TakesEffectOnDate;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PricingMethod::class,
            'value' => 'decimal:4',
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
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<ItemCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    public function describe(): string
    {
        return $this->method === null ? 'Mengikuti aturan yang lebih umum' : $this->method->format((string) $this->value);
    }

    public function auditLabel(): string
    {
        return match (true) {
            $this->item_id !== null => Item::query()->findOrFail($this->item_id)->name,
            $this->item_category_id !== null => 'Kategori '.ItemCategory::query()->findOrFail($this->item_category_id)->name,
            default => 'Modul '.app(ModuleRegistry::class)->get((string) $this->module)->name(),
        };
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }

    public function auditVisibleWith(): string
    {
        return 'client-prices.view';
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'module', 'item_category_id', 'item_id'];
    }
}
