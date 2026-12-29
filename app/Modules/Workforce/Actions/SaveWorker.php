<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SaveWorker
{
    public const CODE_PREFIX = 'PK';

    public function __construct(
        private readonly WorkerAccess $access,
        private readonly DocumentNumberer $numberer,
        private readonly WorkerIdentities $identities,
        private readonly SetWorkerRate $setRate,
        private readonly ChangeCrew $crew,
    ) {}

    /**
     * Someone who manages only a project registers workers for that project.
     *
     * @param  array{name: string, class: string, position_id: int, phone: ?string, notes: ?string}  $data
     * @param  ?string  $dailyRate  first daily rate, or null when it is not known yet
     */
    public function register(User $actor, array $data, ?Project $project, Carbon $startsOn, ?string $identityNumber = null, ?string $address = null, ?string $dailyRate = null): Worker
    {
        $this->access->ensureIn($actor, WorkerAccess::MANAGE, $project);

        return DB::transaction(function () use ($actor, $data, $project, $startsOn, $identityNumber, $address, $dailyRate): Worker {
            $worker = Worker::query()->create([
                ...$data,
                'code' => $this->numberer->nextCode(self::CODE_PREFIX),
                'is_active' => true,
                'created_by' => $actor->id,
            ]);

            if ($project !== null) {
                $this->crew->add($actor, $project, [$worker->id], $startsOn);
            }

            if ($identityNumber !== null || $address !== null) {
                $this->identities->save($actor, $worker, $identityNumber, $address);
            }

            if ($dailyRate !== null) {
                $this->setRate->handle($actor, $worker, $dailyRate, $startsOn);
            }

            return $worker;
        }, attempts: 3);
    }

    /**
     * @param  array{name: string, class: string, position_id: int, phone: ?string, notes: ?string}  $data
     */
    public function update(User $actor, Worker $worker, array $data): Worker
    {
        $this->access->ensure($actor, WorkerAccess::MANAGE, $worker);
        $worker->update($data);

        return $worker;
    }

    /**
     * Inactive workers leave every crew. Only a role for the company decides this, because the worker
     * may be employed on projects that the user does not know.
     */
    public function setActive(User $actor, Worker $worker, bool $isActive): void
    {
        $this->access->ensureIn($actor, WorkerAccess::MANAGE, null);

        DB::transaction(function () use ($actor, $worker, $isActive): void {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $worker->update(['is_active' => $isActive]);

            if (! $isActive) {
                $this->crew->leaveAll($actor, $worker);
            }
        });
    }
}
