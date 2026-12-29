<?php

namespace App\Core\Backup\Console;

use App\Core\Backup\Actions\RunBackup;
use App\Core\Backup\BackupStore;
use App\Core\Support\BusinessRuleViolation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('connexis:backup {--berkas : Sertakan dokumen yang belum punya salinan di luar hosting}')]
#[Description('Cadangkan database, dan dokumen bila diminta')]
class BackupCommand extends Command
{
    public function handle(RunBackup $backup, BackupStore $store): int
    {
        try {
            $names = $backup->handle($this->option('berkas'));
        } catch (BusinessRuleViolation $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($names as $name) {
            $this->components->twoColumnDetail($name, 'selesai');
        }

        if ($store->password() === null) {
            $this->components->warn('Cadangan ini tidak berkata sandi. Isi BACKUP_PASSWORD di .env supaya bisa diunduh dan disalin ke tempat lain.');
        }

        return self::SUCCESS;
    }
}
