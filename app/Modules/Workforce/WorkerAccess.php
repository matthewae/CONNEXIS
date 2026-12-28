<?php

namespace App\Modules\Workforce;

use App\Core\Access\AccessControl;
use App\Core\Documents\Models\PersonalFile;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Workers belong to the company, but most people know only the crew of their own project. A role for
 * the company covers every worker, and a role in a project covers the workers of that project.
 */
final class WorkerAccess
{
    public const VIEW = 'workforce.attendance.view';

    public const MANAGE = 'workforce.attendance.manage';

    public const EXPORT = 'workforce.attendance.export';

    public const SEE_WAGES = 'workforce.payroll.view';

    public const SET_WAGES = 'workforce.payroll.manage';

    public const APPROVE_WAGES = 'workforce.payroll.approve';

    public const EXPORT_WAGES = 'workforce.payroll.export';

    public const SEE_OVERTIME = 'workforce.overtime.view';

    public const MANAGE_OVERTIME = 'workforce.overtime.manage';

    public const EXPORT_OVERTIME = 'workforce.overtime.export';

    public const SEE_PERSONAL_DATA = 'personal-data.view';

    public function __construct(private readonly AccessControl $access) {}

    /**
     * @return Builder<Worker>
     */
    public function visible(User $user): Builder
    {
        return $this->access->allows($user, self::VIEW)
            ? Worker::query()
            : Worker::query()->whereHas('crews', fn (Builder $query) => $query->whereIn('project_id', $this->projects($user, self::VIEW)->select('id')));
    }

    /**
     * Whether the user holds a permission for the company, or in a project on which this worker is or was employed.
     */
    public function allows(User $user, string $permission, Worker $worker): bool
    {
        return $this->access->allows($user, $permission)
            || ProjectWorker::query()
                ->whereBelongsTo($worker)
                ->whereIn('project_id', $this->projects($user, $permission)->select('id'))
                ->exists();
    }

    /**
     * People who hand in a file may check it afterwards, even when they may not open those of others.
     */
    public function canOpenFile(User $user, Worker $worker, PersonalFile $file): bool
    {
        return $this->allows($user, self::SEE_PERSONAL_DATA, $worker)
            || ($file->uploaded_by === $user->id && $this->allows($user, self::MANAGE, $worker));
    }

    /**
     * @return Builder<Project>
     */
    public function projects(User $user, string $permission): Builder
    {
        return $this->access->projectsAllowing($user, $permission);
    }

    public function holds(User $user, string $permission, ?Project $project = null): bool
    {
        return $this->access->allows($user, $permission, $project);
    }

    /**
     * Whoever prepares wages and whoever approves them may record that the money was handed over.
     */
    public function canPay(User $user, Project $project): bool
    {
        return $this->holds($user, self::SET_WAGES, $project) || $this->holds($user, self::APPROVE_WAGES, $project);
    }

    public function ensure(User $user, string $permission, Worker $worker): void
    {
        if (! $this->allows($user, $permission, $worker)) {
            throw new AuthorizationException;
        }
    }

    public function ensureIn(User $user, string $permission, ?Project $project): void
    {
        if (! $this->access->allows($user, $permission, $project)) {
            throw new AuthorizationException;
        }
    }
}
