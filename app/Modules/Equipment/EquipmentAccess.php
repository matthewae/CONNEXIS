<?php

namespace App\Modules\Equipment;

use App\Core\Access\AccessControl;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Equipment\Models\EquipmentUnit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may see and handle which units. Units outside every project lie in the store of the company:
 * everyone who works with equipment may see them, but only a role for the company hands them out.
 */
final class EquipmentAccess
{
    public const VIEW = 'equipment.view';

    public const MANAGE = 'equipment.manage';

    public const APPROVE = 'equipment.approve';

    public const EXPORT = 'equipment.export';

    public const VIEW_RENTALS = 'equipment.rentals.view';

    public const MANAGE_RENTALS = 'equipment.rentals.manage';

    public const APPROVE_RENTALS = 'equipment.rentals.approve';

    public const EXPORT_RENTALS = 'equipment.rentals.export';

    public const SEE_PRICES = 'internal-prices.view';

    public const SET_PRICES = 'internal-prices.manage';

    public function __construct(private readonly AccessControl $access) {}

    /**
     * Units in the store, and units that are or were in a project of the user.
     *
     * @return Builder<EquipmentUnit>
     */
    public function visible(User $user): Builder
    {
        if ($this->access->allows($user, self::VIEW)) {
            return EquipmentUnit::query();
        }

        $projects = $this->projects($user, self::VIEW)->select('id');

        return EquipmentUnit::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereNull('project_id')->whereIn('status', UnitStatus::active()))
            ->orWhereIn('project_id', $projects)
            ->orWhereHas('stays', fn (Builder $query) => $query->whereIn('project_id', $projects)));
    }

    /**
     * @return Builder<Project>
     */
    public function projects(User $user, string $permission): Builder
    {
        return $this->access->projectsAllowing($user, $permission);
    }

    /**
     * @param  ?Project  $project  null for the store of the company
     */
    public function holds(User $user, string $permission, ?Project $project): bool
    {
        return $this->access->allows($user, $permission, $project);
    }

    public function ensure(User $user, string $permission, ?Project $project): void
    {
        if (! $this->access->allows($user, $permission, $project)) {
            throw new AuthorizationException;
        }
    }

    /**
     * What the user can do now with a unit at the place where it is.
     *
     * @return list<MovementType>
     */
    public function movementsFor(User $user, EquipmentUnit $unit): array
    {
        $place = $unit->loadMissing('project')->project;

        return array_values(array_filter(
            MovementType::recordable(),
            fn (MovementType $type): bool => $type->suits($unit) && $this->holds($user, $type->permission(), $place),
        ));
    }

    /**
     * Rental costs are recorded by whoever orders rentals and by whoever approves them.
     */
    public function canCharge(User $user, Project $project): bool
    {
        return $this->holds($user, self::SEE_PRICES, $project)
            && ($this->holds($user, self::MANAGE_RENTALS, $project) || $this->holds($user, self::APPROVE_RENTALS, $project));
    }
}
