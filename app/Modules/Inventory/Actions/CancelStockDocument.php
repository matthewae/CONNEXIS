<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Access\AccessControl;
use App\Core\Costing\CostRecorder;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\StockDocumentStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Takes a recorded transaction back with movements in the opposite direction. Both stay in the book.
 */
final class CancelStockDocument
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly StockWriter $stock,
        private readonly CostRecorder $costs,
    ) {}

    public function handle(User $actor, StockDocument $document, string $reason): void
    {
        DB::transaction(function () use ($actor, $document, $reason): void {
            // A return locks its issue as well, so both sides wait for each other.
            $document = StockDocument::query()->with('project')->lockForUpdate()->findOrFail($document->id);

            if (! $this->access->allows($actor, 'inventory.approve', $document->project)) {
                throw new AuthorizationException;
            }

            if ($document->status !== StockDocumentStatus::Recorded) {
                throw new BusinessRuleViolation('Transaksi ini tidak tercatat di stok, jadi tidak ada yang bisa dibatalkan.');
            }

            if ($document->returns()->where('status', StockDocumentStatus::Recorded)->exists()) {
                throw new BusinessRuleViolation('Sebagian barangnya sudah dicatat kembali. Batalkan dulu pencatatan barang kembalinya.');
            }

            $this->stock->reverse($actor, $document);
            $this->costs->reverse($actor, $document, today());
            $document->update(['status' => StockDocumentStatus::Cancelled]);
            $document->recordAudit('voided', note: $reason);
        }, attempts: 5);
    }
}
