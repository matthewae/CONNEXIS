<?php

namespace Tests\Feature\Core\Projects;

use App\Core\Access\DefaultRole;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Projects\ProjectTimeline;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_an_employee_without_projects_is_told_what_to_do(): void
    {
        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()
            ->assertSee('Anda belum ditugaskan ke proyek mana pun');
    }

    public function test_an_administrator_starts_with_the_first_steps(): void
    {
        $this->actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->get('/')
            ->assertOk()
            ->assertSee('Buat proyek pertama');
    }

    public function test_incomplete_and_late_projects_are_listed_for_the_people_who_manage_them(): void
    {
        $this->travelTo('2026-12-23 09:00');
        $late = Project::factory()->create(['name' => 'Rehabilitasi Sekolah', 'ends_on' => '2026-12-17']);
        $manager = $this->memberOf($late, DefaultRole::ProjectManager);
        Project::factory()->create(['name' => 'Gudang Cikarang', 'ends_on' => null]);
        Project::factory()->create(['name' => 'Proyek Lama', 'ends_on' => '2025-01-01', 'status' => ProjectStatus::Completed]);

        $this->actingAs($manager)->get('/')
            ->assertSee('Seharusnya selesai 17 Desember 2026')
            ->assertDontSee('Gudang Cikarang')
            ->assertDontSee('Proyek Lama');

        $this->actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->get('/')
            ->assertSee('Tanggal selesai belum diisi')
            ->assertSee('Belum ada karyawan')
            ->assertDontSee('Proyek Lama');

        $this->actingAs($this->memberOf($late, DefaultRole::SiteSupervisor))->get('/')
            ->assertSee('Rehabilitasi Sekolah')
            ->assertDontSee('Perlu dilengkapi');
    }

    public function test_schedules_are_placed_on_the_month_axis(): void
    {
        $today = Carbon::parse('2026-12-23');
        $running = Project::factory()->make(['starts_on' => '2026-11-01', 'ends_on' => '2027-02-28', 'client_id' => 1]);
        $endless = Project::factory()->make(['starts_on' => '2020-01-01', 'ends_on' => null, 'client_id' => 1]);

        $timeline = ProjectTimeline::for(collect([$running]), $today);
        $this->assertSame(['Nov 2026', 'Des', 'Jan 2027', 'Feb'], array_column($timeline->months, 'label'));
        $this->assertEquals([0.0, 100.0], [$timeline->bars[0]['left'], $timeline->bars[0]['width']]);
        $this->assertEqualsWithDelta(43.3, $timeline->today, 0.1);

        $timeline = ProjectTimeline::for(collect([$endless]), $today);
        $this->assertCount(15, $timeline->months);
        $this->assertTrue($timeline->bars[0]['isOpenEnded']);
        $this->assertEquals([0.0, 100.0], [$timeline->bars[0]['left'], $timeline->bars[0]['width']]);
    }
}
