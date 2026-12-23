<?php

namespace App\Core\Catalog\Actions;

use App\Core\Access\AccessControl;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemPrice;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class SetItemPrice
{
    public function __construct(private readonly AccessControl $access) {}

    /**
     * Older prices stay as they are, so that a report about last month keeps the prices of last month.
     */
    public function handle(User $actor, Item $item, string $price, CarbonInterface $from, ?Vendor $vendor = null, ?Project $project = null): ItemPrice
    {
        $this->ensureAllowed($actor, $project);

        return DB::transaction(function () use ($actor, $item, $price, $from, $vendor, $project): ItemPrice {
            Item::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            $scope = ['item_id' => $item->id, 'vendor_id' => $vendor?->id, 'project_id' => $project?->id];
            $entry = ItemPrice::query()->where($scope)->whereDate('effective_from', $from)->first()
                ?? new ItemPrice([...$scope, 'effective_from' => $from->toDateString()]);
            $entry->fill(['price' => $price, 'created_by' => $actor->id])->save();

            return $entry;
        });
    }

    public function cancel(User $actor, ItemPrice $price): void
    {
        $this->ensureAllowed($actor, $price->loadMissing('project')->project);

        if (! $price->isScheduled()) {
            throw new BusinessRuleViolation('Harga yang sudah berlaku tidak bisa dihapus. Catat harga baru sebagai gantinya.');
        }

        $price->delete();
    }

    private function ensureAllowed(User $actor, ?Project $project): void
    {
        if (! $this->access->allows($actor, 'internal-prices.manage', $project)) {
            throw new AuthorizationException;
        }
    }
}
