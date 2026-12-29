<?php

namespace App\Core\System;

use App\Core\System\Models\SystemTask;
use Illuminate\Support\Str;

/**
 * Remembers when background work last ran, so the server page can tell when it stopped.
 */
final class SystemTasks
{
    public function succeeded(TaskName $task, ?string $message = null): void
    {
        SystemTask::query()->updateOrCreate(['name' => $task->value], ['succeeded_at' => now(), 'message' => $message]);
    }

    public function failed(TaskName $task, string $message): void
    {
        SystemTask::query()->updateOrCreate(['name' => $task->value], ['failed_at' => now(), 'message' => Str::limit($message, 490)]);
    }

    public function find(TaskName $task): ?SystemTask
    {
        return SystemTask::query()->firstWhere('name', $task->value);
    }
}
