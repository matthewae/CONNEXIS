<?php

namespace Tests\Feature\Core\Notifications;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Notifications\Livewire\NotificationIndex;
use App\Core\Notifications\UserNotice;
use App\Core\Projects\Actions\AssignProjectMember;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class UserNoticeTest extends TestCase
{
    public function test_an_employee_hears_about_a_new_assignment(): void
    {
        $project = Project::factory()->create(['name' => 'Ruko Taman Sari']);
        $user = User::factory()->create();

        app(AssignProjectMember::class)->handle($this->userWithRole(DefaultRole::CompanyAdministrator), $project, $user, Role::fromDefault(DefaultRole::SiteSupervisor));

        $this->actingAs($user)->get('/notifikasi')->assertOk()
            ->assertSee('Anda ditugaskan ke Ruko Taman Sari')->assertSee('Pengawas Lapangan')->assertSee('belum dibaca');
    }

    public function test_opening_a_notice_marks_it_as_read_and_leads_to_the_page(): void
    {
        $user = User::factory()->create();
        $user->notify(new UserNotice('Dokumen disetujui', 'Diputuskan Bagus.', '/proyek/7/dokumen/3'));

        Livewire::actingAs($user)->test(NotificationIndex::class)
            ->call('open', $user->unreadNotifications()->firstOrFail()->id)
            ->assertRedirect('/proyek/7/dokumen/3');

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_notices_of_someone_else_stay_private(): void
    {
        $owner = User::factory()->create();
        $owner->notify(new UserNotice('Rahasia proyek', 'Isi', '/'));
        $stranger = User::factory()->create();

        $page = Livewire::actingAs($stranger)->test(NotificationIndex::class)->assertDontSee('Rahasia proyek')->assertSee('Belum ada notifikasi');
        $page->call('markAllAsRead');
        $this->assertSame(1, $owner->unreadNotifications()->count());

        $page->call('open', $owner->notifications()->firstOrFail()->id)->assertNotFound();
        $this->assertSame(1, $owner->unreadNotifications()->count());
    }

    public function test_email_is_sent_only_after_the_company_turned_it_on(): void
    {
        $user = User::factory()->create();
        $notice = new UserNotice('Judul', 'Isi', '/');
        $this->assertSame(['database'], $notice->via($user));

        Notification::fake();
        Setting::query()->create(['key' => 'notifications.email', 'value' => true, 'effective_from' => today()]);
        $this->app->forgetScopedInstances();

        $this->assertSame(['database', 'mail'], $notice->via($user));
        $mail = $notice->toMail($user);
        $this->assertSame('Judul', $mail->subject);
        $this->assertSame(url('/'), $mail->actionUrl);
    }
}
