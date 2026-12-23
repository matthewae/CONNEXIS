<?php

namespace App\Core\Settings\Actions;

use App\Core\Access\AccessControl;
use App\Core\Audit\AuditTrail;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Models\Setting;
use App\Core\Settings\SettingCatalog;
use App\Core\Settings\SettingDefinition;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class ChangeSetting
{
    public function __construct(
        private readonly SettingCatalog $catalog,
        private readonly Settings $settings,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Store a value from a date. A null value makes the project follow the company again.
     */
    public function handle(User $actor, string $key, ?Project $project, mixed $value, CarbonInterface $from): void
    {
        $setting = $this->catalog->get($key);
        $this->ensureAllowed($actor, $setting, $project);

        if ($value === null && $project === null) {
            throw new BusinessRuleViolation('Pengaturan perusahaan harus memiliki nilai.');
        }

        $scope = ['key' => $key, 'project_id' => $project?->id];
        $before = $this->settings->effective($key, $project?->id, $from->toDateString());
        $current = $before === null ? $this->inherited($setting, $project) : $before->value;

        if ($this->isSame($current, $value) && $before?->effective_from->isSameDay($from) !== true) {
            throw new BusinessRuleViolation('Nilai itu sudah berlaku pada tanggal tersebut.');
        }

        DB::transaction(function () use ($actor, $setting, $project, $value, $from, $scope, $current): void {
            $entry = Setting::query()->where($scope)->whereDate('effective_from', $from)->lockForUpdate()->first()
                ?? new Setting([...$scope, 'effective_from' => $from->toDateString()]);
            $entry->fill(['value' => $value, 'created_by' => $actor->id])->save();

            $this->audit->record('scheduled', 'setting', $entry->id, $setting->label,
                ['value' => $this->describe($setting, $current)],
                ['value' => $this->describe($setting, $value), 'effective_from' => $from->toDateString()],
                $project?->id,
            );
        });

        $this->settings->forget();
    }

    /**
     * Withdraw a change that has not started yet.
     */
    public function cancel(User $actor, Setting $entry): void
    {
        $setting = $this->catalog->get($entry->key);
        $this->ensureAllowed($actor, $setting, $entry->loadMissing('project')->project);

        if (! $entry->isScheduled()) {
            throw new BusinessRuleViolation('Nilai yang sudah berlaku tidak bisa dibatalkan. Atur nilai baru sebagai gantinya.');
        }

        DB::transaction(function () use ($entry, $setting): void {
            $entry->delete();
            $this->audit->record('schedule_cancelled', 'setting', $entry->id, $setting->label,
                before: ['value' => $this->describe($setting, $entry->value), 'effective_from' => $entry->effective_from->toDateString()],
                projectId: $entry->project_id,
            );
        });

        $this->settings->forget();
    }

    private function ensureAllowed(User $actor, SettingDefinition $setting, ?Project $project): void
    {
        $allowed = $project === null
            ? $this->access->allows($actor, 'settings.manage')
            : $setting->perProject && $this->access->allows($actor, 'projects.manage', $project);

        if (! $allowed) {
            throw new AuthorizationException;
        }
    }

    private function inherited(SettingDefinition $setting, ?Project $project): mixed
    {
        return $project === null ? $setting->default : null;
    }

    private function isSame(mixed $first, mixed $second): bool
    {
        return is_numeric($first) && is_numeric($second) ? (float) $first === (float) $second : $first === $second;
    }

    private function describe(SettingDefinition $setting, mixed $value): string
    {
        return $value === null ? 'Mengikuti perusahaan' : $setting->format($value);
    }
}
