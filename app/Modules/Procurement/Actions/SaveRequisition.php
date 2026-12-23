<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Access\AccessControl;
use App\Core\Catalog\Models\Item;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Stores a request as a draft, or corrects one that has not been submitted or was rejected.
 */
final class SaveRequisition
{
    private const NUMBER_CODE = 'PB';

    public function __construct(
        private readonly AccessControl $access,
        private readonly DocumentNumberer $numberer,
        private readonly ChangeRequisition $change,
    ) {}

    /**
     * @param  array{purpose: string, needed_on: string, notes: ?string}  $data
     * @param  non-empty-list<array{item_id: int, unit_id: int, quantity: string, notes: ?string}>  $lines
     * @param  bool  $submit  also ask for approval; when that fails, nothing is stored
     */
    public function handle(User $actor, Project $project, ?Requisition $requisition, array $data, array $lines, bool $submit = false): Requisition
    {
        if (! $this->access->allows($actor, 'procurement.requests.manage', $project)) {
            throw new AuthorizationException;
        }

        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah selesai atau dibatalkan, jadi tidak menerima permintaan baru.');
        }

        return DB::transaction(function () use ($actor, $project, $requisition, $data, $lines, $submit): Requisition {
            if ($requisition === null) {
                $requisition = Requisition::query()->create([
                    ...$data,
                    'number' => $this->numberer->next(self::NUMBER_CODE, $project, today()),
                    'project_id' => $project->id,
                    'requested_by' => $actor->id,
                    'status' => RequisitionStatus::Draft,
                ]);
            } else {
                $requisition = Requisition::query()->whereBelongsTo($project)->lockForUpdate()->findOrFail($requisition->id);

                if (! $requisition->status->isEditable()) {
                    throw new BusinessRuleViolation('Permintaan ini sudah diajukan, jadi tidak bisa diubah. Tarik pengajuannya dulu.');
                }

                $requisition->update($data);
            }

            $this->saveLines($requisition, $lines);

            if ($submit) {
                $this->change->submit($actor, $requisition);
            }

            return $requisition;
        }, attempts: 3);
    }

    /**
     * @param  non-empty-list<array{item_id: int, unit_id: int, quantity: string, notes: ?string}>  $lines
     */
    private function saveLines(Requisition $requisition, array $lines): void
    {
        $wasStored = ! $requisition->wasRecentlyCreated;
        $before = $this->describe($requisition);
        $items = Item::query()->whereKey(array_column($lines, 'item_id'))->with('conversions')->get()->keyBy('id');
        $requisition->items()->delete();

        foreach ($lines as $line) {
            $item = $items->get($line['item_id']) ?? throw new BusinessRuleViolation('Salah satu barang sudah tidak ada di katalog. Muat ulang halaman ini.');

            $requisition->items()->create([
                ...$line,
                'unit_factor' => $item->factorOf($line['unit_id']) ?? throw new BusinessRuleViolation("{$item->name} tidak memiliki satuan itu. Pilih satuan yang lain."),
                'status' => RequisitionItemStatus::Open,
            ]);
        }

        $after = $this->describe($requisition);

        if ($wasStored && $before !== $after) {
            $requisition->recordAudit('updated', ['lines' => $before], ['lines' => $after]);
        }
    }

    /**
     * @return list<string>
     */
    private function describe(Requisition $requisition): array
    {
        return array_values($requisition->items()->with('item', 'unit')->get()
            ->map(fn (RequisitionItem $line): string => "{$line->item->name}: ".IndonesianNumber::format($line->quantity)." {$line->unit->symbol}")
            ->all());
    }
}
