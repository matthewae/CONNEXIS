<?php

namespace Tests\Feature\Core\Backup;

use App\Core\Backup\BackupArchive;
use App\Core\Backup\BackupStore;
use App\Core\Documents\Models\Document;
use App\Core\Documents\PersonalFiles;
use App\Core\Projects\Models\Client;
use App\Core\System\SystemTasks;
use App\Core\System\TaskName;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Restoring drops every table, so these tests use a database file of their own.
 */
class BackupTest extends TestCase
{
    private const PASSWORD = 'sandi-cadangan';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = storage_path('framework/testing/'.Str::random(12));
        File::makeDirectory($this->folder, recursive: true);
        File::put("{$this->folder}/aktif.sqlite", '');
        File::put("{$this->folder}/uji.sqlite", '');

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => "{$this->folder}/aktif.sqlite",
            'backup.password' => self::PASSWORD,
        ]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--seed' => true, '--seeder' => AccessSeeder::class]);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function refreshDatabase(): void
    {
        // The database file is created above.
    }

    private function backup(): string
    {
        $this->artisan('connexis:backup')->assertSuccessful();

        return app(BackupStore::class)->latestDatabase()->name;
    }

    public function test_a_restore_brings_back_the_exact_data_and_opens_the_application_again(): void
    {
        $note = "Baris 1\nBaris 2; -- bukan komentar\r\n'kutip' \"ganda\" \\ garis miring 🏗️";
        $client = Client::factory()->create(['name' => $note, 'address' => '']);
        $phone = $client->phone;
        $backup = $this->backup();
        $client->update(['name' => 'Rusak']);
        User::factory()->create(['email' => 'setelah@cadangan.id']);
        Schema::drop('notifications');

        $this->travel(5)->minutes();
        $this->artisan('connexis:restore', ['arsip' => $backup, '--force' => true])->assertSuccessful();

        $restored = Client::query()->sole();
        $this->assertSame([$note, '', $phone], [$restored->name, $restored->address, $restored->phone]);
        $this->assertDatabaseMissing('users', ['email' => 'setelah@cadangan.id']);
        $this->assertTrue(Schema::hasTable('notifications'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'restored', 'subject_type' => 'backup']);
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_the_data_that_a_restore_replaces_is_backed_up_first(): void
    {
        $backup = $this->backup();
        Client::factory()->create(['name' => 'Dicatat setelah cadangan']);

        $this->travel(5)->minutes();
        $this->artisan('connexis:restore', ['arsip' => $backup, '--force' => true])->assertSuccessful();
        $this->assertDatabaseCount('clients', 0);

        $previous = app(BackupStore::class)->latestDatabase()->name;
        $this->assertNotSame($backup, $previous);
        $this->artisan('connexis:restore', ['arsip' => $previous, '--force' => true])->assertSuccessful();
        $this->assertDatabaseHas('clients', ['name' => 'Dicatat setelah cadangan']);
    }

    public function test_a_restore_without_the_confirmation_word_changes_nothing(): void
    {
        $this->backup();
        Client::factory()->create();

        $this->artisan('connexis:restore')
            ->expectsQuestion('Ketik PULIHKAN untuk melanjutkan', 'ya')
            ->assertFailed();

        $this->assertDatabaseCount('clients', 1);
    }

    public function test_a_rehearsal_leaves_the_data_in_use_alone_and_empties_the_test_database(): void
    {
        $this->backup();
        Client::factory()->create();

        $this->artisan('connexis:restore', ['--uji' => "{$this->folder}/uji.sqlite"])
            ->expectsOutputToContain('Cadangan ini bisa dipulihkan')
            ->assertSuccessful();

        $this->assertDatabaseCount('clients', 1);
        config(['database.connections.uji' => ['driver' => 'sqlite', 'database' => "{$this->folder}/uji.sqlite"]]);
        $this->assertSame([], Schema::connection('uji')->getTables());
    }

    public function test_a_rehearsal_in_the_database_in_use_is_refused(): void
    {
        $this->backup();
        Client::factory()->create();

        $this->artisan('connexis:restore', ['--uji' => "{$this->folder}/aktif.sqlite", '--force' => true])
            ->expectsOutputToContain('Database uji harus berbeda')
            ->assertFailed();

        $this->assertDatabaseCount('clients', 1);
    }

    public function test_a_backup_cannot_be_read_without_its_password(): void
    {
        $path = app(BackupStore::class)->path($this->backup());

        $this->assertTrue(app(BackupStore::class)->isEncrypted($path));
        $this->assertStringNotContainsString('CREATE TABLE', (string) file_get_contents($path));

        config(['backup.password' => 'sandi-lain']);
        $this->artisan('connexis:restore', ['--force' => true])
            ->expectsOutputToContain('Kata sandi cadangan tidak cocok')
            ->assertFailed();
    }

    public function test_an_incomplete_backup_is_refused_before_anything_is_deleted(): void
    {
        $archive = BackupArchive::open(app(BackupStore::class)->path($this->backup()), self::PASSWORD);
        $archive->extract(BackupArchive::DATABASE, "{$this->folder}/lengkap.sql");
        File::put("{$this->folder}/terpotong.sql", substr(File::get("{$this->folder}/lengkap.sql"), 0, 5000));
        BackupArchive::create("{$this->folder}/terpotong.zip", self::PASSWORD, $archive->manifest(), [BackupArchive::DATABASE => "{$this->folder}/terpotong.sql"]);
        Client::factory()->create();

        $this->artisan('connexis:restore', ['arsip' => "{$this->folder}/terpotong.zip", '--force' => true])->assertFailed();

        $this->assertDatabaseCount('clients', 1);
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_every_document_leaves_the_hosting_once_and_can_be_put_back(): void
    {
        Storage::fake('luar');
        config(['backup.remote_disk' => 'luar']);
        $versions = Document::factory()->count(2)->create()->map(fn (Document $document) => $document->latestVersion);
        $versions->each(fn ($version) => Storage::disk('local')->put($version->path, "isi {$version->id}"));
        $owner = User::factory()->create();
        $card = app(PersonalFiles::class)->add($owner, $owner, 'identity_card', 'KTP', UploadedFile::fake()->image('ktp.jpg'));
        $sealedCard = Storage::disk('local')->get($card->path);

        $this->artisan('connexis:backup', ['--berkas' => true])->assertSuccessful();
        $this->travel(1)->day();
        $this->artisan('connexis:backup', ['--berkas' => true])->assertSuccessful();

        $archives = array_values(array_filter(Storage::disk('luar')->files(), fn (string $name): bool => str_starts_with($name, 'berkas-')));
        $this->assertCount(1, $archives);
        $this->assertCount(3, Storage::disk('luar')->files());

        Storage::disk('local')->delete([$versions[0]->path, $card->path]);
        Storage::disk('local')->put($versions[1]->path, 'lebih baru');
        $this->artisan('connexis:restore', ['arsip' => Storage::disk('luar')->path($archives[0])])->assertSuccessful();

        $this->assertSame("isi {$versions[0]->id}", Storage::disk('local')->get($versions[0]->path));
        $this->assertSame('lebih baru', Storage::disk('local')->get($versions[1]->path));
        $this->assertSame($sealedCard, Storage::disk('local')->get($card->path));
    }

    public function test_a_backup_without_password_never_leaves_the_hosting(): void
    {
        Storage::fake('luar');
        config(['backup.remote_disk' => 'luar', 'backup.password' => null]);

        $this->artisan('connexis:backup')->expectsOutputToContain('membutuhkan BACKUP_PASSWORD')->assertFailed();

        $this->assertSame([], Storage::disk('luar')->files());
        $this->assertTrue(app(SystemTasks::class)->find(TaskName::BackupCopy)->hasFailed());
        $this->assertFalse(app(SystemTasks::class)->find(TaskName::Backup)->hasFailed());
    }

    public function test_old_backups_are_deleted_but_the_newest_one_always_stays(): void
    {
        config(['backup.keep_local_days' => 14]);
        $this->freezeSecond();
        $first = $this->backup();
        $second = $this->backup();
        $this->assertNotSame($first, $second);

        $this->travel(15)->days();
        app(BackupStore::class)->pruneLocal();
        $this->assertSame([$second], array_column(app(BackupStore::class)->all(), 'name'));

        $third = $this->backup();
        $this->assertSame([$third], array_column(app(BackupStore::class)->all(), 'name'));
    }

    public function test_readable_data_left_by_a_stopped_process_is_deleted(): void
    {
        $leftover = app(BackupStore::class)->temporaryPath();
        File::put($leftover, 'CREATE TABLE');
        touch($leftover, now()->subDay()->getTimestamp());

        $this->backup();

        $this->assertFileDoesNotExist($leftover);
    }
}
