<?php

namespace App\Modules\Equipment\Models;

use App\Core\Projects\Models\Project;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A period in which a unit was in a project. Both the day of arrival and the day of departure count.
 *
 * @property int $id
 * @property int $equipment_unit_id
 * @property int $project_id
 * @property Carbon $starts_on
 * @property ?Carbon $ends_on null while it is still there
 * @property int $opened_by the movement that brought it
 * @property ?int $closed_by the movement that took it away
 * @property-read EquipmentUnit $unit
 * @property-read Project $project
 */
#[Fillable(['equipment_unit_id', 'project_id', 'starts_on', 'ends_on', 'opened_by', 'closed_by'])]
class EquipmentStay extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    /**
     * @return BelongsTo<EquipmentUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(EquipmentUnit::class, 'equipment_unit_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Calendar days on site of one unit. A day on which it was lost and found again counts once.
     *
     * @param  Collection<int, self>  $stays  of one unit, the earliest first
     */
    public static function days(Collection $stays, CarbonInterface $from, CarbonInterface $until): int
    {
        $days = 0;
        $next = $from;

        foreach ($stays as $stay) {
            $start = max($next, $stay->starts_on);
            $end = $stay->ends_on === null ? $until : min($until, $stay->ends_on);

            if ($end->gte($start)) {
                $days += (int) $start->diffInDays($end) + 1;
                $next = $end->copy()->addDay();
            }
        }

        return $days;
    }

    /**
     * Only stays that touch the period.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  on stays
     * @return Builder<TModel>
     */
    public static function overlapping(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->where('starts_on', '<=', $until)->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $from));
    }
}
