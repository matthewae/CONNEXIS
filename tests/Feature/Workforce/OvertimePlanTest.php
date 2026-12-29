<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Settings\Models\Setting;
use App\Core\Support\BusinessRuleViolation;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Livewire\OvertimeForm;
use App\Modules\Workforce\Livewire\OvertimeIndex;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeDraw;
use App\Modules\Workforce\OvertimeMethod;
use App\Modules\Workforce\OvertimeOption;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\Queries\OvertimeOptions;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class OvertimePlanTest extends TestCase
{
    use PlansOvertime;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openProject();
    }

    private function form(string $date = self::DATE): Testable
    {
        return Livewire::actingAs($this->supervisor)->withQueryParams(['tanggal' => $date])->test(OvertimeForm::class, ['project' => $this->project]);
    }

    /**
     * @return array<string, ?string> why each worker cannot join, by name
     */
    private function problems(string $until = '18:00', string $date = self::DATE): array
    {
        return app(OvertimeOptions::class)->for($this->project, Carbon::parse($date), $until)
            ->mapWithKeys(fn (OvertimeOption $option): array => [$option->worker->name => $option->problem])
            ->all();
    }

    private function setting(string $key, mixed $value): void
    {
        Setting::query()->create(['key' => $key, 'value' => $value, 'effective_from' => '2026-12-01']);
        $this->app->forgetScopedInstances();
    }

    public function test_only_people_who_were_there_the_whole_day_can_stay(): void
    {
        $this->worker('Budi');
        $this->worker('Cici', AttendanceStatus::Sick);
        $this->worker('Dedi', AttendanceStatus::HalfDay);
        $this->worker('Eka', checkedOutAt: '15:00');
        $this->worker('Fani', checkedOutAt: null);
        Worker::factory()->onCrewOf($this->project)->create(['name' => 'Gani']);
        $this->attend(Worker::factory()->internal()->onCrewOf($this->project)->create(['name' => 'Hadi']));

        $this->assertSame([
            'Budi' => null,
            'Cici' => 'Sakit',
            'Dedi' => 'Hadir setengah hari',
            'Eka' => 'Pulang 15.00',
            'Fani' => null,
            'Gani' => 'Absensinya belum diisi',
            // Internal workers finish at 17.00.
            'Hadi' => 'Jam kerjanya sampai 17.00',
        ], $this->problems('17:00'));
    }

    public function test_a_draw_chooses_only_people_who_can_stay_and_keeps_everyone_else_in_order(): void
    {
        $able = [$this->worker('Budi')->id, $this->worker('Cici')->id, $this->worker('Dedi')->id];
        $this->worker('Eka', AttendanceStatus::Absent);

        $this->form()->assertSee('3 orang ikut undian')->assertSee('1 orang tidak bisa ikut')
            ->set('purpose', 'Cor kolom')->set('count', '2')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('workforce.overtime.show', [$this->project, OvertimeAssignment::query()->sole()]));

        $overtime = OvertimeAssignment::query()->sole();
        $candidates = $overtime->candidates()->orderBy('draw_rank')->get();
        $this->assertSame([OvertimeStatus::Draft, OvertimeMethod::Random, '18:00', 14], [$overtime->status, $overtime->method, $overtime->planned_end, $overtime->lookback_days]);
        $this->assertEqualsCanonicalizing($able, $candidates->pluck('worker_id')->all());
        $this->assertSame([OvertimeCandidateStatus::Selected, OvertimeCandidateStatus::Selected, OvertimeCandidateStatus::Reserve], $candidates->pluck('status')->all());
        $this->assertSame(
            $candidates->map(fn (OvertimeCandidate $candidate): array => [$candidate->worker_id, $candidate->draw_number])->all(),
            array_map(fn ($ticket): array => [$ticket->workerId, $ticket->number], OvertimeDraw::run((int) $overtime->draw_seed, $candidates->pluck('recent_count', 'worker_id')->all())),
        );

        $log = AuditLog::query()->where('action', 'drawn')->sole();
        $this->assertSame([$this->supervisor->id, (string) $overtime->draw_seed, '3 orang'], [$log->user_id, $log->after['draw_seed'] ?? null, $log->after['pool'] ?? null]);
        $this->assertCount(2, $log->after['workers'] ?? []);
        $this->actingAs($this->userWithRole(DefaultRole::SuperAdministrator))->get(route('audit.index'))->assertOk()->assertSee('Paling lambat sampai')->assertSee('18.00');
    }

    public function test_a_draw_needs_enough_people(): void
    {
        $this->worker('Budi');

        $this->form()->set('purpose', 'Cor kolom')->set('count', '2')->call('save')
            ->assertDispatched('toast', type: 'error', message: 'Hanya 1 orang yang memenuhi syarat. Kurangi jumlahnya.');

        $this->assertDatabaseEmpty(OvertimeAssignment::class);
    }

    public function test_recent_overtime_on_any_project_counts_for_the_draw(): void
    {
        $budi = $this->worker('Budi');
        $this->attend($budi, date: '2026-12-09');
        $this->attend($budi, date: '2026-12-08');
        $this->approved($this->pickOn('2026-12-09', $budi));
        // One day too long ago.
        $this->approved($this->pickOn('2026-12-08', $budi));
        $other = $this->project;
        $this->project = Project::factory()->withModules()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $budi->crews()->create(['project_id' => $this->project->id, 'joined_on' => '2026-01-01']);
        $this->attend($budi, date: '2026-12-22');
        $this->approved($this->pickOn('2026-12-22', $budi));
        // A plan that nobody submitted is not overtime.
        $this->attend($budi, date: '2026-12-21');
        $this->pickOn('2026-12-21', $budi);
        $this->project = $other;
        $this->supervisor = $this->memberOf($other, DefaultRole::SiteSupervisor);

        $this->assertSame(2, $this->candidate($this->draw(1), $budi)->recent_count);
        $this->form()->assertSee('Sudah masuk lembur 003/SPKL');
    }

    public function test_nobody_has_two_overtimes_on_one_day(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->pick($budi);

        $this->assertSame(['Budi' => "Sudah masuk lembur {$overtime->number}"], $this->problems());

        $other = Project::factory()->withModules()->create();
        $budi->crews()->create(['project_id' => $other->id, 'joined_on' => '2026-01-01']);
        $option = app(OvertimeOptions::class)->for($other, Carbon::parse(self::DATE), '18:00')->sole();
        // The other project is not named, and there is no attendance there anyway.
        $this->assertSame('Absensinya belum diisi', $option->problem);

        $this->expectException(BusinessRuleViolation::class);
        $this->pick($budi);
    }

    public function test_the_limits_per_day_and_week_are_respected(): void
    {
        $budi = $this->worker('Budi');
        $this->attend($budi, date: '2026-12-22');
        $this->attend($budi, date: '2026-12-19');
        $this->pickOn('2026-12-22', $budi);
        // The Saturday before belongs to another week.
        $this->pickOn('2026-12-19', $budi);

        $this->setting('workforce.overtime.weekly_limit', 4);
        $this->assertNull($this->problems()['Budi']);

        $this->setting('workforce.overtime.weekly_limit', 3);
        $this->assertSame('Sudah 2 jam lembur minggu ini, batasnya 3 jam', $this->problems()['Budi']);

        $this->setting('workforce.overtime.daily_limit', 1);
        $this->assertSame('Lebih dari batas 1 jam sehari', $this->problems()['Budi']);
    }

    public function test_people_are_picked_by_hand(): void
    {
        $budi = $this->worker('Budi');
        $this->worker('Cici');

        $this->form()->set('method', 'manual')->set('purpose', 'Cor kolom')->call('save')->assertHasErrors('picked')
            ->set('picked', [(string) $budi->id])->set('until', '17.30')->call('save')->assertHasNoErrors();

        $overtime = OvertimeAssignment::query()->sole();
        $this->assertSame([OvertimeMethod::Manual, '17:30', 1, null], [$overtime->method, $overtime->planned_end, $overtime->requested_count, $overtime->draw_seed]);
        $this->assertSame([$budi->id, '16:00', OvertimeCandidateStatus::Selected], [$overtime->candidates->sole()->worker_id, $overtime->candidates->sole()->starts_at, $overtime->candidates->sole()->status]);
        $this->assertSame(["Budi ({$budi->code})"], AuditLog::query()->where('action', 'picked')->sole()->after['workers'] ?? null);
    }

    public function test_someone_who_cannot_stay_is_refused_even_when_the_page_sends_the_name(): void
    {
        $cici = $this->worker('Cici', AttendanceStatus::Sick);
        $stranger = Worker::factory()->create();

        $this->form()->set('method', 'manual')->set('purpose', 'Cor kolom')->set('picked', [$cici->id])->call('save')
            ->assertDispatched('toast', type: 'error', message: 'Cici tidak bisa ikut lembur. Sakit.');
        $this->form()->set('method', 'manual')->set('purpose', 'Cor kolom')->set('picked', [$stranger->id])->call('save')
            ->assertDispatched('toast', type: 'error');

        $this->assertDatabaseEmpty(OvertimeAssignment::class);
    }

    public function test_earlier_days_are_picked_by_hand_only(): void
    {
        $budi = $this->worker('Budi');
        $this->attend($budi, date: '2026-12-21');

        $this->form('2026-12-21')->assertSet('method', 'manual')->assertSee('Undian hanya untuk lembur hari ini.')
            ->set('method', 'random')->set('purpose', 'Cor kolom')->set('count', '1')->call('save')->assertDispatched('toast', type: 'error')
            ->set('method', 'manual')->set('picked', [$budi->id])->call('save')->assertHasNoErrors()->assertRedirect();

        $this->assertSame('2026-12-21', OvertimeAssignment::query()->sole()->work_date->toDateString());
    }

    public function test_tomorrow_is_too_early(): void
    {
        $this->form('2026-12-24')->assertSee('Pilih tanggalnya dulu')
            ->set('purpose', 'Cor kolom')->set('method', 'manual')->set('picked', [$this->worker('Budi')->id])->call('save')
            ->assertDispatched('toast', type: 'error');

        $this->assertDatabaseEmpty(OvertimeAssignment::class);
    }

    public function test_overtime_ends_in_time(): void
    {
        $this->worker('Budi');

        $this->form()->set('purpose', 'Cor kolom')->set('count', '1')->set('until', 'sore')->call('save')->assertHasErrors('until')
            ->set('until', '18.30')->call('save')->assertDispatched('toast', type: 'error', message: 'Lembur di proyek ini paling lambat sampai 18.00.');

        $this->setting('workforce.overtime.latest_end', '19:00');
        $this->form()->assertSet('until', '19.00')->set('purpose', 'Cor kolom')->set('count', '1')->call('save')->assertHasNoErrors()->assertRedirect();
    }

    public function test_a_day_without_attendance_leads_to_the_attendance_page(): void
    {
        $this->form()->assertSee('belum diisi')->assertSee(route('workforce.attendance.day', [$this->project, self::DATE]));
    }

    public function test_only_people_with_the_permission_plan_overtime(): void
    {
        $this->actingAs($this->manager)->get(route('workforce.overtime.create', $this->project))->assertForbidden();
        $this->actingAs($this->manager)->get(route('workforce.overtime.index', $this->project))->assertOk()->assertDontSee('Atur lembur');
        $this->actingAs($this->memberOf($this->project, DefaultRole::WarehouseOfficer))->get(route('workforce.overtime.index', $this->project))->assertForbidden();
        $this->actingAs($this->supervisor)->get(route('workforce.overtime.create', $this->project))->assertOk();
    }

    public function test_a_closed_project_takes_no_overtime(): void
    {
        $budi = $this->worker('Budi');
        $this->project->update(['status' => ProjectStatus::Completed]);

        $this->expectExceptionMessage('Proyek ini sudah ditutup');
        $this->pick($budi);
    }

    public function test_the_list_shows_whose_turn_it_is(): void
    {
        $budi = $this->worker('Budi');
        $this->worker('Cici');
        $this->approved($this->pick($budi));

        Livewire::actingAs($this->supervisor)->test(OvertimeIndex::class, ['project' => $this->project])
            ->assertSee('Rabu, 23 Des 2026')->assertSee('1 orang')
            ->assertViewHas('turns', fn ($turns): bool => $turns->map(fn (array $turn): array => [$turn['name'], $turn['count'], $turn['minutes']])->all() === [['Cici', 0, 0], ['Budi', 1, 120]]);
    }
}
