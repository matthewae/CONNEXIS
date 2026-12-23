<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Documents\Models\PersonalFile;
use App\Core\Documents\PersonalFiles;
use App\Models\User;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkerFileKind;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identity cards and other files about a worker.
 */
final class WorkerFiles
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly PersonalFiles $files,
    ) {}

    public function add(User $actor, Worker $worker, WorkerFileKind $kind, UploadedFile $file, ?string $note): PersonalFile
    {
        $this->access->ensure($actor, WorkerAccess::MANAGE, $worker);

        return $this->files->add($actor, $worker, $kind->value, $this->label($worker, $kind), $file, $note);
    }

    public function open(User $actor, Worker $worker, PersonalFile $file, bool $download): Response
    {
        if (! $this->access->canOpenFile($actor, $worker, $file)) {
            throw new AuthorizationException;
        }

        return $this->files->open($file, $this->label($worker, WorkerFileKind::from($file->kind)), $download);
    }

    public function remove(User $actor, Worker $worker, PersonalFile $file, string $reason): void
    {
        $this->access->ensure($actor, WorkerAccess::MANAGE, $worker);
        $this->access->ensure($actor, WorkerAccess::SEE_PERSONAL_DATA, $worker);

        $this->files->remove($file, $this->label($worker, WorkerFileKind::from($file->kind)), $reason);
    }

    private function label(Worker $worker, WorkerFileKind $kind): string
    {
        return "{$kind->label()}, {$worker->auditLabel()}";
    }
}
