<?php

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Models\StockDocumentItem;
use App\Modules\Inventory\StockDocumentStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What can still come back of the goods that left with one issue.
 */
final class ReturnableLines
{
    /**
     * @return array<int, BigDecimal> base quantity per line of the issue
     */
    public function of(StockDocument $issue): array
    {
        $returned = StockDocumentItem::query()
            ->whereHas('document', fn ($query) => $query->where('issue_id', $issue->id)->where('status', StockDocumentStatus::Recorded))
            ->groupBy('item_id')
            ->selectRaw('item_id, SUM(base_quantity) as quantity')
            ->toBase()
            ->pluck('quantity', 'item_id');

        return $issue->items->mapWithKeys(fn (StockDocumentItem $line): array => [
            $line->id => BigDecimal::of($line->base_quantity)->minus(BigDecimal::of((string) ($returned[$line->item_id] ?? 0))->toScale(4, RoundingMode::HalfUp)),
        ])->all();
    }
}
