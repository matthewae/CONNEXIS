<?php

namespace App\Modules\Procurement\Queries;

use App\Core\Catalog\ItemOptions;
use App\Core\Catalog\ReferencePrices;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use Brick\Math\BigDecimal;

/**
 * What can be bought for a project, in the form that the item picker needs, with the reference price
 * of the catalog as a suggestion. Check internal-prices.view before passing it to a screen.
 */
final class PurchaseOptions
{
    public function __construct(
        private readonly OrderableLines $orderable,
        private readonly ItemOptions $catalog,
        private readonly ReferencePrices $prices,
    ) {}

    /**
     * Approved items that still have to be bought.
     *
     * @param  int|null  $orderId  the order being edited, whose own quantities stay available
     * @return list<array<string, mixed>>
     */
    public function requested(Project $project, ?int $orderId = null): array
    {
        return $this->withPrices($project, $this->orderable->options($project, $orderId));
    }

    /**
     * Requested items first, then the whole catalog, for a purchase that may also be unplanned.
     *
     * @return list<array<string, mixed>> the id is "p12" for line 12 of a request and "b5" for item 5
     */
    public function anything(Project $project): array
    {
        return $this->withPrices($project, [
            ...array_map(fn (array $option): array => [...$option, 'id' => "p{$option['id']}"], $this->orderable->options($project)),
            ...array_map(fn (array $option): array => [...$option, 'id' => "b{$option['id']}", 'item_id' => $option['id'], 'factor' => '1', 'defaults' => []], $this->catalog->all()),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return list<array<string, mixed>>
     */
    private function withPrices(Project $project, array $options): array
    {
        $prices = $this->prices->for(array_values(array_unique(array_column($options, 'item_id'))), $project, today());

        return array_map(function (array $option) use ($prices): array {
            $price = $prices[$option['item_id']] ?? null;
            $option['defaults']['unit_price'] = $price === null ? '' : IndonesianNumber::format(BigDecimal::of($price)->multipliedBy($option['factor']), 2);

            return $option;
        }, $options);
    }
}
