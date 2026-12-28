<?php

namespace App\Modules\Equipment\Models;

use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\UsageEntry;
use App\Modules\Equipment\UsageState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What one unit did on one day in one project.
 *
 * The cost is an internal price and only owned units have one: rented units cost their rent, whether
 * they work or not. It stays null as long as nobody has set a rate.
 *
 * @property int $id
 * @property int $equipment_unit_id
 * @property int $project_id
 * @property Carbon $used_on
 * @property UsageState $state
 * @property ?string $hours
 * @property ?string $notes
 * @property ?string $rate as it was when the cost was recorded
 * @property ?RateBasis $rate_basis
 * @property ?string $cost
 * @property int $created_by
 * @property Carbon $updated_at
 * @property-read EquipmentUnit $unit
 * @property-read Project $project
 * @property-read User $author
 */
#[Fillable(['equipment_unit_id', 'project_id', 'used_on', 'state', 'hours', 'notes', 'rate', 'rate_basis', 'cost', 'created_by'])]
class EquipmentUsage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'used_on' => 'date',
            'state' => UsageState::class,
            'hours' => 'decimal:2',
            'rate' => 'decimal:2',
            'rate_basis' => RateBasis::class,
            'cost' => 'decimal:2',
        ];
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
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function entry(): UsageEntry
    {
        return new UsageEntry($this->state, $this->hours, $this->notes);
    }
}
