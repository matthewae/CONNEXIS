<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Catalog\ItemTracking;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Modules\Procurement\Contracts\FulfilsRequests;
use App\Modules\Procurement\Contracts\RequestedUnits;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionFulfilment;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\Queries\RequisitionProgress;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Keeps count of requested goods that another module delivers.
 */
final class TrackFulfilment implements RequestFulfilment
{
    public function __construct(
        private readonly RequisitionProgress $progress,
        private readonly UpdateRequisitionProgress $updateProgress,
    ) {}

    public function open(Project $project, ?FulfilsRequests $except = null): array
    {
        $planned = $except?->exists ? $this->of($except)->pluck('requisition_item_id')->all() : [];
        $lines = RequisitionItem::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->where('status', RequisitionItemStatus::Open)
                    ->whereHas('requisition', fn (Builder $query) => $query->whereBelongsTo($project)->whereIn('status', [RequisitionStatus::Approved, RequisitionStatus::Purchasing])))
                ->orWhereKey($planned))
            ->whereRelation('item', 'tracking', ItemTracking::Unit)
            ->with('requisition')
            ->orderBy('requisition_id')
            ->orderBy('id')
            ->get();
        $progress = $this->progress->of($lines, exceptSource: $except);
        $open = [];

        foreach ($lines as $line) {
            $count = $progress[$line->id]->remaining()->toScale(0, RoundingMode::Down)->toInt();

            if ($count > 0) {
                $open[] = new RequestedUnits(
                    $line->id, $line->requisition_id, $line->requisition->number, $line->requisition->purpose,
                    $line->requisition->needed_on, $line->item_id, $count, $line->notes,
                );
            }
        }

        return $open;
    }

    public function plan(FulfilsRequests $document, Project $project, array $counts): void
    {
        $counts = array_filter($counts);
        $earlier = $this->of($document);
        $lines = $this->lock($project, [...array_keys($counts), ...$earlier->pluck('requisition_item_id')->all()]);
        $progress = $this->progress->of($lines, exceptSource: $document);

        foreach ($counts as $lineId => $count) {
            $line = $lines->find($lineId);
            $isOpen = $line !== null && $line->requisition->status->isPurchasable() && $line->status === RequisitionItemStatus::Open;

            if ($line === null || (! $isOpen && ! $earlier->contains('requisition_item_id', $lineId))) {
                throw new BusinessRuleViolation('Salah satu permintaan sudah lengkap, ditutup, atau dibatalkan. Muat ulang halaman ini.');
            }

            if ($progress[$line->id]->remaining()->isLessThan($count)) {
                throw new BusinessRuleViolation("{$line->item->name} yang masih diminta tinggal {$line->inRequestedUnit($progress[$line->id]->remaining())}, sesuai {$line->requisition->number}.");
            }

            RequisitionFulfilment::query()->updateOrCreate(
                ['requisition_item_id' => $lineId, 'source_type' => $document->getMorphClass(), 'source_id' => $document->getKey()],
                ['planned_quantity' => $count],
            );
        }

        $earlier->whereNotIn('requisition_item_id', array_keys($counts))->each(fn (RequisitionFulfilment $fulfilment) => $fulfilment->delete());
        $this->updateProgress->handle($lines->pluck('requisition_id'));
    }

    public function deliver(FulfilsRequests $document, Project $project, array $counts): void
    {
        $counts = array_filter($counts);
        $lines = $this->lock($project, array_keys($counts));
        $fulfilments = $this->of($document)->keyBy('requisition_item_id');

        foreach ($counts as $lineId => $count) {
            $fulfilment = $fulfilments->get($lineId) ?? throw new BusinessRuleViolation('Permintaan barangnya sudah berubah. Muat ulang halaman ini.');
            $fulfilment->update(['fulfilled_quantity' => (string) BigDecimal::of($fulfilment->fulfilled_quantity)->plus($count)]);
        }

        $this->updateProgress->handle($lines->pluck('requisition_id'));
    }

    public function settle(FulfilsRequests $document): void
    {
        $fulfilments = $this->of($document);
        $requisitionIds = RequisitionItem::query()->whereKey($fulfilments->pluck('requisition_item_id'))->pluck('requisition_id');

        foreach ($fulfilments as $fulfilment) {
            BigDecimal::of($fulfilment->fulfilled_quantity)->isZero()
                ? $fulfilment->delete()
                : $fulfilment->update(['planned_quantity' => $fulfilment->fulfilled_quantity]);
        }

        $this->updateProgress->handle($requisitionIds);
    }

    /**
     * Whoever plans for the same request waits here, just like someone who orders for it.
     *
     * @param  list<int>  $lineIds
     * @return Collection<int, RequisitionItem>
     */
    private function lock(Project $project, array $lineIds): Collection
    {
        $requisitionIds = RequisitionItem::query()->whereKey($lineIds)->pluck('requisition_id');
        Requisition::query()->whereKey($requisitionIds)->whereBelongsTo($project)->orderBy('id')->lockForUpdate()->get();

        return RequisitionItem::query()
            ->whereKey($lineIds)
            ->whereRelation('requisition', 'project_id', $project->id)
            ->with('requisition', 'item', 'unit')
            ->get();
    }

    /**
     * @return Collection<int, RequisitionFulfilment>
     */
    private function of(FulfilsRequests $document): Collection
    {
        return RequisitionFulfilment::query()
            ->where('source_type', $document->getMorphClass())
            ->where('source_id', $document->getKey())
            ->orderBy('id')
            ->get();
    }
}
