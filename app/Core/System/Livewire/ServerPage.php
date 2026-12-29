<?php

namespace App\Core\System\Livewire;

use App\Core\Audit\AuditTrail;
use App\Core\Backup\Actions\RunBackup;
use App\Core\Backup\BackupFile;
use App\Core\Backup\BackupStore;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\System\AppVersion;
use App\Core\System\Check;
use App\Core\System\CheckState;
use App\Core\System\Notifications\TestMail;
use App\Core\System\ServerChecks;
use App\Core\System\SystemTasks;
use App\Core\System\TaskName;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Livewire\Component;
use Throwable;

/**
 * Shows whether the hosting gives the application what it needs, and keeps the backups.
 */
class ServerPage extends Component
{
    use ShowsBusinessRules;

    public function mount(): void
    {
        $this->authorize('system.manage');
    }

    /**
     * Only the database. Documents can take minutes, so they leave with the nightly run.
     */
    public function backup(RunBackup $backup, AuditTrail $audit): void
    {
        $this->authorize('system.manage');

        $audit->record('backed_up', 'backup', null, $backup->handle()[0]);
        $this->toast('Cadangan selesai dibuat.');
    }

    public function sendTestMail(SystemTasks $tasks): void
    {
        $this->authorize('system.manage');

        try {
            Notification::sendNow(auth()->user(), new TestMail);
        } catch (Throwable $exception) {
            report($exception);
            $tasks->failed(TaskName::Mail, 'Periksa MAIL_HOST, MAIL_PORT, MAIL_USERNAME, dan MAIL_PASSWORD. Jawaban server: '.$exception->getMessage());
            $this->dispatch('toast', message: 'Email belum terkirim. Penyebabnya ada di baris Email.', type: 'error');

            return;
        }

        $tasks->succeeded(TaskName::Mail);
        $this->toast('Email uji dikirim ke '.auth()->user()->email.'.');
    }

    public function applyEnvironment(ServerChecks $checks): void
    {
        $this->authorize('system.manage');

        // Without the cache every request reads .env itself. Building a new cache here is not possible,
        // because config:cache starts a second application inside this request.
        if ($checks->environmentIsStale()) {
            Artisan::call('config:clear');
        }

        $this->redirectRoute('system.index');
    }

    public function render(ServerChecks $checks, BackupStore $backups): View
    {
        $this->authorize('system.manage');

        $results = $checks->all();
        $files = $backups->all();

        return view('system.index', [
            'checks' => $results,
            'problems' => count(array_filter($results, fn (Check $check): bool => $check->state !== CheckState::Good)),
            'environmentIsStale' => $checks->environmentIsStale(),
            'version' => AppVersion::current(),
            'backups' => $files,
            'downloadable' => array_column(array_filter($files, fn (BackupFile $file): bool => $backups->isEncrypted($backups->path($file->name))), 'name'),
        ])->title('Server');
    }
}
