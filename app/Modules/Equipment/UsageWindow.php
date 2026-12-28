<?php

namespace App\Modules\Equipment;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * How long everyone who records usage may still change a day. After that only an approver may, because
 * reports that were already read depend on it.
 */
final class UsageWindow
{
    public function __construct(private readonly Settings $settings, private readonly EquipmentAccess $access) {}

    /**
     * Last day on which the usage of a date may be changed by everyone who records it.
     */
    public function lastDay(Project $project, Carbon $date): Carbon
    {
        return $date->copy()->addDays((int) $this->settings->get('equipment.usage.edit_days', $project));
    }

    public function isOpenFor(User $user, Project $project, Carbon $date): bool
    {
        return $project->status->isOpen()
            && ! $date->isAfter(today())
            && ($this->access->holds($user, EquipmentAccess::APPROVE, $project)
                || ($this->lastDay($project, $date)->gte(today()) && $this->access->holds($user, EquipmentAccess::MANAGE, $project)));
    }
}
