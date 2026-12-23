<?php

namespace App\Modules\Inventory\Contracts;

use Illuminate\Database\Query\Builder;

/**
 * Reads the stock book. The two methods select different columns on purpose: what is meant for a
 * client can never carry a cost, a vendor, or an internal note.
 */
interface StockLedger
{
    /**
     * Columns: id, item_id, item_code, item_name, unit_symbol, occurred_on, quantity_in, quantity_out, remaining.
     */
    public function volumes(LedgerFilter $filter): Builder;

    /**
     * The same rows with, in addition: warehouse_id, type, vendor_name, reference_number, source_type,
     * source_id, description, value, remaining_value, reverses_id. The type is a MovementType. Check
     * internal-prices.view before showing a value.
     */
    public function details(LedgerFilter $filter): Builder;
}
