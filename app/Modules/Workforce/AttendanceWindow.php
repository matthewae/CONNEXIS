<?php

namespace App\Modules\Workforce;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use Illuminate\Support\Carbon;

/**
 * How long attendance may be changed directly. After that, wages may depend on it and a change needs approval.
 */
final class AttendanceWindow
{
    public function __construct(private readonly Settings $settings) {}

    public function isOpen(Project $project, Carbon $date): bool
    {
        return ! $date->isAfter(today()) && $this->lastDay($project, $date)->gte(today());
    }

    /**
     * Last day on which the attendance of a date may be changed directly.
     */
    public function lastDay(Project $project, Carbon $date): Carbon
    {
        return $date->copy()->addDays((int) $this->settings->get('workforce.attendance.edit_days', $project));
    }

    /**
     * Attendance is about what has happened, on a project that still runs.
     */
    public function ensureRecordable(Project $project, Carbon $date): void
    {
        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah ditutup, jadi absensinya tidak bisa diubah.');
        }

        if ($date->isAfter(today())) {
            throw new BusinessRuleViolation('Absensi untuk hari yang belum tiba tidak bisa diisi.');
        }
    }
}
