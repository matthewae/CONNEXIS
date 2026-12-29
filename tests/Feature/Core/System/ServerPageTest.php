<?php

namespace Tests\Feature\Core\System;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Backup\BackupStore;
use App\Core\System\Check;
use App\Core\System\CheckState;
use App\Core\System\Livewire\ServerPage;
use App\Core\System\Notifications\TestMail;
use App\Core\System\ServerChecks;
use App\Core\System\SystemTasks;
use App\Core\System\TaskName;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ServerPageTest extends TestCase
{
    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->administrator = $this->userWithRole(DefaultRole::SuperAdministrator);
    }

    private function check(string $label): Check
    {
        return collect(app(ServerChecks::class)->all())->firstOrFail(fn (Check $check): bool => $check->label === $label);
    }

    private function backupName(): string
    {
        Livewire::actingAs($this->administrator)->test(ServerPage::class)->call('backup')->assertDispatched('toast');

        return app(BackupStore::class)->latestDatabase()->name;
    }

    #[TestWith(['/pengaturan/server'])]
    #[TestWith(['/pengaturan/server/laporan'])]
    #[TestWith(['/pengaturan/server/cadangan/connexis-20261223-010000.zip'])]
    public function test_only_the_super_administrator_reaches_the_server_pages(string $address): void
    {
        foreach ([DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager] as $role) {
            $this->actingAs($this->userWithRole($role))->get($address)->assertForbidden();
        }
    }

    public function test_the_page_lists_what_needs_attention_first(): void
    {
        $this->actingAs($this->administrator)->get('/pengaturan/server')
            ->assertOk()
            ->assertSeeInOrder(['Cron', 'Belum pernah berjalan', 'Bermasalah', 'Penyimpanan berkas', 'Bisa ditulis']);
    }

    public function test_a_backup_can_be_made_and_downloaded_and_both_are_recorded(): void
    {
        config(['backup.password' => 'rahasia']);
        $name = $this->backupName();

        $this->actingAs($this->administrator)->get("/pengaturan/server/cadangan/{$name}")->assertOk()->assertDownload($name);

        $this->assertSame(['backed_up', 'downloaded'], AuditLog::query()->where('subject_type', 'backup')->orderBy('id')->pluck('action')->all());
    }

    public function test_a_backup_without_password_cannot_be_downloaded(): void
    {
        config(['backup.password' => null]);
        $name = $this->backupName();
        config(['backup.password' => 'rahasia']);

        $this->actingAs($this->administrator)->get("/pengaturan/server/cadangan/{$name}")->assertForbidden();
        $this->actingAs($this->administrator)->get('/pengaturan/server')->assertDontSee("cadangan/{$name}");
    }

    public function test_a_wrong_disk_for_copies_is_reported_and_leaves_the_pages_working(): void
    {
        config(['backup.remote_disk' => 'salah-ketik', 'backup.password' => 'rahasia']);

        Livewire::actingAs($this->administrator)->test(ServerPage::class)->call('backup')->assertDispatched('toast', type: 'error');

        $this->assertSame(CheckState::Good, $this->check('Cadangan')->state);
        $this->assertSame(CheckState::Bad, $this->check('Salinan di luar hosting')->state);
        $this->app['env'] = 'production';
        $this->actingAs($this->administrator)->get('/')->assertOk()->assertSee('Salinan di luar hosting: gagal');
    }

    #[TestWith(['connexis-20200101-000000.zip'])]
    #[TestWith(['.env'])]
    #[TestWith(['..%2F..%2F..%2F.env'])]
    public function test_only_existing_backups_can_be_downloaded(string $name): void
    {
        $this->actingAs($this->administrator)->get("/pengaturan/server/cadangan/{$name}")->assertNotFound();
    }

    public function test_the_test_email_goes_to_the_own_address(): void
    {
        Notification::fake();

        Livewire::actingAs($this->administrator)->test(ServerPage::class)->call('sendTestMail');

        Notification::assertSentTo($this->administrator, TestMail::class);
        $this->assertNotNull(app(SystemTasks::class)->find(TaskName::Mail)->succeeded_at);
    }

    public function test_the_answer_of_the_mail_server_is_shown_after_a_failed_email(): void
    {
        Mail::extend('rusak', fn () => throw new TransportException('535 Incorrect authentication data'));
        config(['mail.mailers.rusak' => ['transport' => 'rusak'], 'mail.default' => 'rusak']);

        Livewire::actingAs($this->administrator)->test(ServerPage::class)
            ->call('sendTestMail')
            ->assertSee('Gagal terkirim')
            ->assertSee('535 Incorrect authentication data');
    }

    public function test_the_report_is_a_pdf(): void
    {
        $response = $this->actingAs($this->administrator)->get('/pengaturan/server/laporan')->assertOk();

        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_error_details_are_a_problem_in_production(): void
    {
        $this->app['env'] = 'production';

        config(['app.debug' => true]);
        $this->assertSame(CheckState::Bad, $this->check('Mode aplikasi')->state);

        config(['app.debug' => false]);
        $this->assertSame(CheckState::Good, $this->check('Mode aplikasi')->state);
    }

    public function test_cron_is_a_problem_once_it_stops(): void
    {
        app(SystemTasks::class)->succeeded(TaskName::Scheduler, '8.3.6');
        $this->assertSame(CheckState::Good, $this->check('Cron')->state);

        $this->travel(3)->hours();
        $this->assertSame(CheckState::Bad, $this->check('Cron')->state);
    }

    public function test_the_home_page_warns_only_administrators_and_only_in_production(): void
    {
        $this->actingAs($this->administrator)->get('/')->assertDontSee('Server perlu diperiksa');

        $this->app['env'] = 'production';

        $this->actingAs($this->administrator)->get('/')->assertSee('Server perlu diperiksa')->assertSee('Cron: belum pernah berjalan');
        $this->actingAs($this->userWithRole(DefaultRole::ProjectManager))->get('/')->assertDontSee('Server perlu diperiksa');
    }
}
