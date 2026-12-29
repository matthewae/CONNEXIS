<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Access\AccessControl;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Models\StockDocumentItem;
use App\Modules\Inventory\Queries\ReturnableLines;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Brings unused goods of an issue back to the warehouse from which they came.
 */
final class RecordReturn
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly DocumentNumberer $numberer,
        private readonly ReturnableLines $returnable,
        private readonly PostStockDocument $post,
    ) {}

    /**
     * @param  array<int, string>  $quantities  per line of the issue, in the unit of that line
     */
    public function handle(User $actor, StockDocument $issue, string $returnedOn, array $quantities, ?string $reason): StockDocument
    {
        return DB::transaction(function () use ($actor, $issue, $returnedOn, $quantities, $reason): StockDocument {
            $issue = StockDocument::query()->with('project', 'items.item', 'items.unit')->lockForUpdate()->findOrFail($issue->id);
            $on = Carbon::parse($returnedOn);

            if (! $this->access->allows($actor, 'inventory.manage', $issue->project)) {
                throw new AuthorizationException;
            }

            if ($issue->type !== StockDocumentType::Issue || $issue->status !== StockDocumentStatus::Recorded) {
                throw new BusinessRuleViolation('Pengeluaran ini sudah dibatalkan, jadi tidak ada barang yang bisa kembali.');
            }

            if ($on->lt($issue->occurred_on)) {
                throw new BusinessRuleViolation("Barangnya baru keluar pada {$issue->occurred_on->translatedFormat('j M Y')}, jadi tidak bisa kembali sebelum itu.");
            }

            $rows = $this->rows($issue, $quantities);

            if ($rows === []) {
                throw new BusinessRuleViolation('Isi jumlah yang kembali pada paling sedikit satu barang.');
            }

            $document = StockDocument::query()->create([
                'number' => $this->numberer->next(StockDocumentType::Return->numberCode(), $issue->project, $on),
                'type' => StockDocumentType::Return,
                'project_id' => $issue->project_id,
                'warehouse_id' => $issue->warehouse_id,
                'issue_id' => $issue->id,
                'occurred_on' => $on,
                'reason' => $reason,
                'status' => StockDocumentStatus::Pending,
                'created_by' => $actor->id,
            ]);
            $document->items()->createMany($rows);
            $this->post->handle($document);

            return $document;
        }, attempts: 5);
    }

    /**
     * @param  array<int, string>  $quantities
     * @return list<array<string, mixed>>
     */
    private function rows(StockDocument $issue, array $quantities): array
    {
        $remaining = $this->returnable->of($issue);

        return array_values($issue->items
            ->filter(fn (StockDocumentItem $line): bool => BigDecimal::of($quantities[$line->id] ?? '0')->isPositive())
            ->map(function (StockDocumentItem $line) use ($quantities, $remaining): array {
                $base = BigDecimal::of($quantities[$line->id])->multipliedBy($line->unit_factor)->toScale(4, RoundingMode::HalfUp);

                if ($base->isGreaterThan($remaining[$line->id])) {
                    $most = IndonesianNumber::format($remaining[$line->id]->dividedBy($line->unit_factor, 4, RoundingMode::Down));

                    throw new BusinessRuleViolation("{$line->item->name} yang bisa kembali paling banyak {$most} {$line->unit->symbol}.");
                }

                return [
                    'item_id' => $line->item_id,
                    'unit_id' => $line->unit_id,
                    'unit_factor' => $line->unit_factor,
                    'quantity' => $quantities[$line->id],
                    'base_quantity' => (string) $base,
                ];
            })->all());
    }
}
