<?php

namespace App\Core\Costing;

use App\Core\Costing\Models\CostEntry;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The only way in which modules add costs to a project. Call it inside the transaction that causes
 * the cost, so that both are stored or neither is.
 */
final class CostRecorder
{
    public function __construct(private readonly ChargeWriter $charges) {}

    /**
     * The client price follows at once when a margin applies.
     *
     * @param  list<CostLine>  $lines
     */
    public function record(User $actor, Project $project, string $module, Model $source, DateTimeInterface $on, array $lines): void
    {
        foreach ($lines as $line) {
            $quantity = BigDecimal::of($line->quantity);

            if ($quantity->isZero() && BigDecimal::of($line->totalCost)->isZero()) {
                continue;
            }

            $entry = CostEntry::query()->create([
                'project_id' => $project->id,
                'module' => $module,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'item_id' => $line->itemId,
                'description' => $line->description,
                'occurred_on' => $on,
                'quantity' => $line->quantity,
                'unit_cost' => $quantity->isZero() ? $line->totalCost : (string) BigDecimal::of($line->totalCost)->dividedBy($quantity, 4, RoundingMode::HalfUp),
                'total_cost' => $line->totalCost,
                'is_chargeable' => $line->isChargeable,
                'reverses_id' => $line->reversesId,
                'created_by' => $actor->id,
            ]);
            $this->charges->price($actor, $entry->setRelation('project', $project));
        }
    }

    /**
     * Take back everything a transaction still costs, on the date of the cancellation. What it took back
     * itself, because someone corrected it earlier, stays as it is.
     */
    public function reverse(User $actor, Model $source, DateTimeInterface $on): void
    {
        $entries = $this->entriesOf($source);
        $settled = $entries->whereIn('reverses_id', $entries->modelKeys());

        foreach ($entries->except([...$settled->modelKeys(), ...$settled->pluck('reverses_id')->all()]) as $entry) {
            $this->record($actor, $entry->project, $entry->module, $source, $on, [new CostLine(
                description: "Batal: {$entry->description}",
                quantity: (string) BigDecimal::of($entry->quantity)->negated(),
                totalCost: (string) BigDecimal::of($entry->total_cost)->negated(),
                itemId: $entry->item_id,
                isChargeable: $entry->is_chargeable,
                reversesId: $entry->id,
            )]);
        }
    }

    /**
     * @return Collection<int, CostEntry>
     */
    public function entriesOf(Model $source): Collection
    {
        return CostEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->with('project')
            ->oldest('id')
            ->get();
    }
}
