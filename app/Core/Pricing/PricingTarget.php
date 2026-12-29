<?php

namespace App\Core\Pricing;

use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;

/**
 * What a margin applies to: a whole module, one category, or one item.
 */
final readonly class PricingTarget
{
    private function __construct(
        public ?string $module = null,
        public ?int $categoryId = null,
        public ?int $itemId = null,
    ) {}

    public static function module(string $key): self
    {
        return new self(module: $key);
    }

    public static function category(ItemCategory $category): self
    {
        return new self(categoryId: $category->id);
    }

    public static function item(Item $item): self
    {
        return new self(itemId: $item->id);
    }

    /**
     * @return array{module: ?string, item_category_id: ?int, item_id: ?int}
     */
    public function columns(): array
    {
        return ['module' => $this->module, 'item_category_id' => $this->categoryId, 'item_id' => $this->itemId];
    }

    /**
     * A fixed price only makes sense for something that has one price.
     *
     * @return list<PricingMethod>
     */
    public function methods(): array
    {
        return $this->itemId === null ? [PricingMethod::Percentage, PricingMethod::FixedMarkup] : PricingMethod::cases();
    }
}
