<?php

namespace App\Core\Backup\Console;

use App\Core\Access\Actions\SynchronizeAccess;
use App\Core\Audit\AuditTrail;
use App\Core\Backup\Actions\RestoreFiles;
use App\Core\Backup\Actions\RunBackup;
use App\Core\Backup\BackupArchive;
use App\Core\Backup\BackupConnection;
use App\Core\Backup\BackupStore;
use App\Core\Backup\DatabaseRestore;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('connexis:restore
    {arsip? : Nama cadangan di server, atau alamat lengkap berkas zip. Tanpa nama, cadangan terbaru yang dipakai}
    {--uji= : Pulihkan ke database lain untuk mencoba. Data yang dipakai aplikasi tidak disentuh}
    {--force : Lewati konfirmasi}')]
#[Description('Kembalikan database atau dokumen dari cadangan')]
class RestoreCommand extends Command
{
    public function __construct(
        private readonly BackupStore $store,
        private readonly DatabaseRestore $database,
        private readonly RestoreFiles $files,
        private readonly RunBackup $backup,
        private readonly SynchronizeAccess $access,
        private readonly AuditTrail $audit,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $sql = $this->store->temporaryPath();

        try {
            $path = $this->archivePath();
            $archive = BackupArchive::open($path, $this->store->password());
            $this->components->info('Memakai '.basename($path).' dari '.$archive->manifest()['created_at'].'.');

            if (! $archive->hasDatabase()) {
                $this->components->info($this->files->handle($archive).' berkas dikembalikan. Berkas yang masih ada tidak ditimpa.');

                return self::SUCCESS;
            }

            $archive->extract(BackupArchive::DATABASE, $sql);
            $this->database->verify($sql);

            return is_string($this->option('uji')) && $this->option('uji') !== ''
                ? $this->rehearse($archive, $sql, $this->option('uji'))
                : $this->restore($archive, $sql, $path);
        } catch (BusinessRuleViolation $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            if (is_file($sql)) {
                unlink($sql);
            }
        }
    }

    private function archivePath(): string
    {
        $name = $this->argument('arsip')
            ?? $this->store->latestDatabase()->name
            ?? throw new BusinessRuleViolation('Belum ada cadangan di server ini. Buat dengan connexis:backup.');

        return is_file($name) ? $name : $this->store->path($name);
    }

    /**
     * Prove that the backup works without touching the data in use, then empty the test database again.
     */
    private function rehearse(BackupArchive $archive, string $sql, string $name): int
    {
        $connection = $this->connect($archive, $name);

        if ($connection->getDatabaseName() === DB::connection()->getDatabaseName()) {
            throw new BusinessRuleViolation('Database uji harus berbeda dari database yang dipakai aplikasi.');
        }

        $schema = $connection->getSchemaBuilder();

        // Without the name, tables of every other database on the account are listed too.
        if ($schema->getTables($schema->getCurrentSchemaListing()) !== [] && ! $this->option('force')
            && ! $this->confirm("Semua tabel di {$name} akan dihapus. Lanjutkan?")) {
            return self::FAILURE;
        }

        $isComplete = $this->load($archive, $sql, $connection);
        $schema->dropAllTables();

        if (! $isComplete) {
            return self::FAILURE;
        }

        $this->components->info("Cadangan ini bisa dipulihkan. Database {$name} sudah dikosongkan lagi.");

        return self::SUCCESS;
    }

    private function restore(BackupArchive $archive, string $sql, string $path): int
    {
        $connection = $this->connect($archive);
        $this->components->warn('Semua data yang dipakai aplikasi sekarang akan diganti dengan isi cadangan ini.');

        if (! $this->option('force') && $this->ask('Ketik PULIHKAN untuk melanjutkan') !== 'PULIHKAN') {
            $this->components->info('Dibatalkan. Tidak ada yang berubah.');

            return self::FAILURE;
        }

        $this->callSilent('down', ['--retry' => 60]);
        $previous = null;

        try {
            // A new server has no data to save yet.
            if (DB::connection()->getSchemaBuilder()->hasTable('system_tasks')) {
                $previous = $this->backup->handle()[0];
                $this->components->twoColumnDetail('Data sebelum pemulihan disimpan', $previous);
            }

            $isComplete = $this->load($archive, $sql, $connection);
            DB::purge();

            // The backup can be older than the application.
            $this->call('migrate', ['--force' => true]);
            $this->access->handle();
            $this->callSilent('cache:clear');
            $this->audit->record('restored', 'backup', null, basename($path));
        } catch (Throwable $exception) {
            report($exception);
            $this->components->error($exception instanceof BusinessRuleViolation ? $exception->getMessage() : 'Pemulihan berhenti di tengah. Rinciannya ada di storage/logs.');
            $isComplete = false;
        }

        if (! $isComplete) {
            $this->components->warn('Aplikasi tetap ditutup. Setelah diperiksa, buka lagi dengan php artisan up.'
                .($previous === null ? '' : " Untuk kembali ke data sebelumnya: php artisan connexis:restore {$previous}"));

            return self::FAILURE;
        }

        $this->callSilent('up');
        $this->components->info('Data sudah dikembalikan dan aplikasi dibuka lagi. Semua orang perlu masuk ulang.');

        return self::SUCCESS;
    }

    private function connect(BackupArchive $archive, ?string $database = null): Connection
    {
        $connection = BackupConnection::open($database);

        if (BackupConnection::isMySql($archive->manifest()['driver']) !== BackupConnection::isMySql($connection->getDriverName())) {
            throw new BusinessRuleViolation('Cadangan ini berasal dari jenis database lain.');
        }

        return $connection;
    }

    /**
     * @return bool whether every table holds as many rows as when the backup was made
     */
    private function load(BackupArchive $archive, string $sql, Connection $connection): bool
    {
        $this->database->run($connection, $sql);

        $tables = $archive->manifest()['tables'] ?? [];
        $differences = $this->database->differences($connection, $tables);
        $this->components->twoColumnDetail('Tabel', (string) count($tables));
        $this->components->twoColumnDetail('Baris', IndonesianNumber::format(array_sum($tables)));

        foreach ($differences as $table) {
            $this->components->error("Jumlah baris tabel {$table} tidak sama dengan saat dicadangkan.");
        }

        return $differences === [];
    }
}
