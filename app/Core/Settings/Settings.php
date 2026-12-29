<?php

namespace App\Core\Settings;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Models\Setting;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads settings. The value of the project wins, then the value of the company, then the default.
 *
 * Always pass the date of the transaction. A payslip for last week then keeps the rules of last week.
 */
final class Settings
{
    /** @var array<string, Collection<int, Setting>> */
    private array $entries = [];

    public function __construct(private readonly SettingCatalog $catalog) {}

    public function get(string $key, ?Project $project = null, ?DateTimeInterface $on = null): mixed
    {
        $setting = $this->catalog->get($key);
        $date = ($on ?? today())->format('Y-m-d');

        if ($project !== null && $setting->perProject) {
            $own = $this->effective($key, $project->id, $date);

            if ($own?->value !== null) {
                return $own->value;
            }
        }

        return $this->effective($key, null, $date)->value ?? $setting->default;
    }

    /**
     * The entry that applies on a date for exactly this scope, or null when the scope has none.
     */
    public function effective(string $key, ?int $projectId, string $date): ?Setting
    {
        return $this->history($key, $projectId)
            ->first(fn (Setting $entry): bool => $entry->effective_from->toDateString() <= $date);
    }

    /**
     * Entries of one scope, newest first. Entries dated after today are scheduled changes.
     *
     * @return Collection<int, Setting>
     */
    public function history(string $key, ?int $projectId): Collection
    {
        return $this->entries["{$key}|{$projectId}"] ??= Setting::query()
            ->where('key', $key)
            ->where('project_id', $projectId)
            ->with('author')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();
    }

    public function forget(): void
    {
        $this->entries = [];
    }
}
