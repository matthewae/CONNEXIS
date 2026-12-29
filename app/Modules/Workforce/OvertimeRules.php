<?php

namespace App\Modules\Workforce;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Queries\OvertimeOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What must hold for every plan, whoever makes it.
 */
final class OvertimeRules
{
    public function __construct(
        private readonly Settings $settings,
        private readonly OvertimeOptions $options,
    ) {}

    public function latestEnd(Project $project, Carbon $date): string
    {
        return $this->settings->get('workforce.overtime.latest_end', $project, $date);
    }

    public function ensureOpen(Project $project): void
    {
        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah ditutup, jadi lemburnya tidak bisa diubah.');
        }
    }

    public function ensureEndsInTime(Project $project, Carbon $date, string $until): void
    {
        $latest = $this->latestEnd($project, $date);

        if ($until > $latest) {
            throw new BusinessRuleViolation('Lembur di proyek ini paling lambat sampai '.ClockTime::write($latest).'.');
        }
    }

    /**
     * Checks again on the server, because someone may have been recorded elsewhere in the meantime. Lock
     * the workers first.
     *
     * @param  list<int>  $workerIds
     * @return Collection<int, OvertimeOption> of these workers, in the order in which they were given
     */
    public function ensureCanJoin(Project $project, Carbon $date, string $until, array $workerIds, ?OvertimeAssignment $except = null): Collection
    {
        $options = $this->options->for($project, $date, $until, $except);

        return collect($workerIds)->mapWithKeys(function (int $id) use ($options): array {
            $option = $options->get($id) ?? throw new BusinessRuleViolation('Salah satu pekerja tidak terdaftar di proyek ini pada tanggal itu. Muat ulang halaman.');

            if ($option->problem !== null) {
                throw new BusinessRuleViolation("{$option->worker->name} tidak bisa ikut lembur. {$option->problem}.");
            }

            return [$id => $option];
        });
    }
}
