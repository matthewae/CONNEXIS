<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Audit\AuditEntry;
use App\Core\Audit\Models\AuditLog;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Settings\Models\Setting;
use App\Models\User;
use App\Modules\Workforce\Actions\ChangeCrew;
use App\Modules\Workforce\Livewire\AttendanceDay;
use App\Modules\Workforce\Livewire\AttendanceWeek;
use App\Modules\Workforce\Livewire\CrewIndex;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    private const PRESENT = ['status' => 'present', 'in' => '08:00', 'out' => '16:00', 'note' => null];

    private Project $project;

    private User $supervisor;

    private Worker $budi;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday.
        $this->travelTo(Carbon::parse('2026-12-23 09:00'));
        $this->project = Project::factory()->withModules()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->budi = Worker::factory()->onCrewOf($this->project)->create(['name' => 'Budi']);
    }

    private function day(string $date = '2026-12-23', ?User $user = null, ?Project $project = null): Testable
    {
        return Livewire::actingAs($user ?? $this->supervisor)->test(AttendanceDay::class, ['project' => $project ?? $this->project, 'date' => $date]);
    }

    /**
     * @param  ?array<string, ?string>  $after
     * @param  ?array<string, ?string>  $before
     * @return array{id: int, before: ?array<string, ?string>, after: ?array<string, ?string>}
     */
    private function row(Worker $worker, ?array $after, ?array $before = null): array
    {
        return ['id' => $worker->id, 'before' => $before, 'after' => $after];
    }

    public function test_a_supervisor_records_a_whole_crew_at_once(): void
    {
        $siti = Worker::factory()->internal()->onCrewOf($this->project)->create(['name' => 'Siti']);
        $joko = Worker::factory()->onCrewOf($this->project)->create(['name' => 'Joko']);

        $this->day()->call('save', [
            $this->row($this->budi, ['status' => 'present', 'in' => '08.05', 'out' => '16.00', 'note' => ' ']),
            $this->row($siti, ['status' => 'half_day', 'in' => '07:00', 'out' => null, 'note' => 'Pulang siang']),
            $this->row($joko, ['status' => 'sick', 'in' => '08:00', 'out' => '16:00', 'note' => 'Demam']),
        ])->assertReturned(['errors' => []])->assertDispatched('toast', message: 'Absensi 3 pekerja disimpan.');

        $records = Attendance::query()->orderBy('worker_id')->get();
        $this->assertSame([
            [$this->budi->id, WorkerClass::External, '1.00', '08:05', '16:00', null],
            [$siti->id, WorkerClass::Internal, '0.50', '07:00', null, 'Pulang siang'],
            // Someone who was not there has no hours.
            [$joko->id, WorkerClass::External, '0.00', null, null, 'Demam'],
        ], $records->map(fn (Attendance $record): array => [$record->worker_id, $record->worker_class, $record->day_fraction, $record->checked_in_at, $record->checked_out_at, $record->note])->all());
        $this->assertSame([$this->supervisor->id, '2026-12-23'], [AttendanceSheet::query()->sole()->recorded_by, AttendanceSheet::query()->sole()->work_date->toDateString()]);

        $log = AuditLog::query()->where('action', 'recorded')->sole();
        $this->assertSame([
            "Hadir, 08.05 sampai 16.00: Budi ({$this->budi->code})",
            "Setengah hari, masuk 07.00 (Pulang siang): Siti ({$siti->code})",
            "Sakit (Demam): Joko ({$joko->code})",
        ], $log->after['attendance'] ?? null);
        $this->assertSame([], $log->before ?? []);
        $this->assertSame('Mengisi', (new AuditEntry($log))->sentence());
    }

    public function test_the_page_knows_the_working_hours_of_each_class_and_project(): void
    {
        Worker::factory()->internal()->onCrewOf($this->project)->create(['name' => 'Siti']);
        $hours = fn (): array => array_map(fn (array $group): array => [$group['label'], $group['from'], $group['until'], count($group['rows'])], $this->day()->viewData('grid')['groups']);
        $this->assertSame([['Internal', '07:00', '17:00', 1], ['Eksternal', '08:00', '16:00', 1]], $hours());

        Setting::query()->create(['key' => 'workforce.hours.external', 'project_id' => $this->project->id, 'value' => ['from' => '09:00', 'until' => '18:00'], 'effective_from' => '2026-12-01']);
        $this->app->forgetScopedInstances();
        $this->assertSame([['Internal', '07:00', '17:00', 1], ['Eksternal', '09:00', '18:00', 1]], $hours());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongHours(): array
    {
        return [
            'not a time' => [['status' => 'present', 'in' => 'pagi', 'out' => null, 'note' => null], 'Tulis jam seperti 07.00.'],
            'no such hour' => [['status' => 'present', 'in' => '24:00', 'out' => null, 'note' => null], 'Tulis jam seperti 07.00.'],
            'leaves before arriving' => [['status' => 'present', 'in' => '16:00', 'out' => '08:00', 'note' => null], 'Jam pulang harus setelah jam masuk.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    #[DataProvider('wrongHours')]
    public function test_wrong_hours_are_pointed_out_and_nothing_is_stored(array $entry, string $error): void
    {
        $joko = Worker::factory()->onCrewOf($this->project)->create();

        $this->day()->call('save', [$this->row($this->budi, $entry), $this->row($joko, self::PRESENT)])
            ->assertReturned(['errors' => [$this->budi->id => $error]]);

        $this->assertDatabaseEmpty(Attendance::class);
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function forgedRows(): array
    {
        return [
            'nothing' => [[]],
            'unknown status' => [[['id' => 1, 'before' => null, 'after' => ['status' => 'overtime', 'in' => null, 'out' => null, 'note' => null]]]],
            'extra field' => [[['id' => 1, 'before' => null, 'after' => [...self::PRESENT, 'day_fraction' => 5]]]],
            'long note' => [[['id' => 1, 'before' => null, 'after' => [...self::PRESENT, 'note' => str_repeat('a', 201)]]]],
            'same worker twice' => [[['id' => 1, 'before' => null, 'after' => self::PRESENT], ['id' => 1, 'before' => null, 'after' => self::PRESENT]]],
            'no worker' => [[['id' => null, 'before' => null, 'after' => self::PRESENT]]],
        ];
    }

    /**
     * @param  array<mixed>  $rows
     */
    #[DataProvider('forgedRows')]
    public function test_rows_that_the_page_cannot_send_are_refused(array $rows): void
    {
        $rows = array_map(fn (array $row): array => $row['id'] === 1 ? [...$row, 'id' => $this->budi->id] : $row, $rows);

        $this->day()->call('save', $rows)->assertHasErrors();

        $this->assertDatabaseEmpty(Attendance::class);
    }

    public function test_attendance_can_be_changed_and_emptied_while_the_day_is_open(): void
    {
        $this->day()->call('save', [$this->row($this->budi, self::PRESENT)]);
        $this->day()->call('save', [$this->row($this->budi, ['status' => 'absent', 'in' => null, 'out' => null, 'note' => null], self::PRESENT)]);
        $this->assertSame('0.00', Attendance::query()->sole()->day_fraction);

        $this->day()->call('save', [$this->row($this->budi, null, ['status' => 'absent', 'in' => null, 'out' => null, 'note' => null])]);
        $this->assertDatabaseEmpty(Attendance::class);
        $this->assertSame(3, AuditLog::query()->where('action', 'recorded')->count());
    }

    public function test_two_supervisors_do_not_overwrite_each_other(): void
    {
        $this->day()->call('save', [$this->row($this->budi, self::PRESENT)]);

        // The second page was opened before the first one was saved.
        $this->day()->call('save', [$this->row($this->budi, ['status' => 'absent', 'in' => null, 'out' => null, 'note' => null])])
            ->assertDispatched('toast', type: 'error', message: 'Absensi Budi baru saja diubah orang lain. Muat ulang halaman untuk melihat isinya.');

        $this->assertSame('1.00', Attendance::query()->sole()->day_fraction);
    }

    public function test_sending_the_same_attendance_twice_changes_nothing(): void
    {
        $this->day()->call('save', [$this->row($this->budi, self::PRESENT)]);
        $this->day()->call('save', [$this->row($this->budi, self::PRESENT)])->assertDispatched('toast', type: 'success', message: 'Tidak ada yang berubah.');

        $this->assertSame(1, AuditLog::query()->where('action', 'recorded')->count());
    }

    public function test_nobody_works_more_than_one_day_per_day(): void
    {
        $other = Project::factory()->withModules()->create(['name' => 'Proyek Rahasia']);
        $this->budi->crews()->create(['project_id' => $other->id, 'joined_on' => '2026-01-01']);
        $half = ['status' => 'half_day', 'in' => '08:00', 'out' => '12:00', 'note' => null];
        $this->day(user: $this->memberOf($other, DefaultRole::SiteSupervisor), project: $other)->call('save', [$this->row($this->budi, $half)]);

        $page = $this->day()->assertDontSee('Proyek Rahasia');
        $this->assertSame(0.5, $page->viewData('grid')['groups'][0]['rows'][0]['elsewhere']);
        $page->call('save', [$this->row($this->budi, self::PRESENT)])
            ->assertDispatched('toast', type: 'error', message: 'Budi sudah tercatat 0,5 hari di proyek lain pada tanggal ini. Jumlahnya tidak bisa lebih dari 1 hari.')
            ->call('save', [$this->row($this->budi, $half)])->assertReturned(['errors' => []]);

        $this->assertSame(1.0, (float) Attendance::query()->sum('day_fraction'));
    }

    public function test_only_people_on_the_crew_that_day_can_be_recorded(): void
    {
        $stranger = Worker::factory()->create(['name' => 'Orang Luar']);
        $new = Worker::factory()->create(['name' => 'Baru']);
        $new->crews()->create(['project_id' => $this->project->id, 'joined_on' => '2026-12-23']);

        $this->day()->call('save', [$this->row($stranger, self::PRESENT)])->assertDispatched('toast', type: 'error');
        $this->day()->call('save', [['id' => 999999, 'before' => null, 'after' => self::PRESENT]])->assertDispatched('toast', type: 'error');
        $this->day('2026-12-22')->assertSee('Budi')->call('save', [$this->row($new, self::PRESENT)])->assertDispatched('toast', type: 'error');

        $this->assertDatabaseEmpty(Attendance::class);
    }

    public function test_days_that_have_not_come_and_closed_projects_cannot_be_recorded(): void
    {
        $this->day('2026-12-24')->assertDontSee('Simpan absensi')->call('save', [$this->row($this->budi, self::PRESENT)])->assertDispatched('toast', type: 'error');

        $this->project->update(['status' => ProjectStatus::Completed]);
        $this->day()->assertDontSee('Simpan absensi')->call('save', [$this->row($this->budi, self::PRESENT)])->assertDispatched('toast', type: 'error');

        $this->assertDatabaseEmpty(Attendance::class);
        $this->actingAs($this->supervisor)->get(route('workforce.attendance.day', [$this->project, '2026-02-31']))->assertNotFound();
        $this->actingAs($this->supervisor)->get(route('workforce.attendance.day', [$this->project, 'besok']))->assertNotFound();
    }

    public function test_viewers_see_attendance_without_changing_it(): void
    {
        $this->day()->call('save', [$this->row($this->budi, self::PRESENT)]);
        $manager = $this->memberOf($this->project, DefaultRole::ProjectManager);

        $this->day(user: $manager)->assertSee('08.00 sampai 16.00')->assertDontSee('Simpan absensi')
            ->call('save', [$this->row($this->budi, null, self::PRESENT)])->assertForbidden();

        $outsider = $this->memberOf(Project::factory()->withModules()->create(), DefaultRole::SiteSupervisor);
        $this->actingAs($outsider)->get(route('workforce.attendance.index', $this->project))->assertNotFound();
        $this->actingAs($this->memberOf($this->project, DefaultRole::EquipmentOfficer))->get(route('workforce.attendance.index', $this->project))->assertForbidden();
        $this->assertDatabaseCount(Attendance::class, 1);
    }

    public function test_the_class_of_a_day_stays_when_the_worker_changes_class_later(): void
    {
        $this->day()->call('save', [$this->row($this->budi, self::PRESENT)]);
        $this->budi->update(['class' => WorkerClass::Internal]);

        $this->assertSame('Eksternal', $this->day()->viewData('grid')['groups'][0]['label']);
    }

    public function test_the_week_adds_up_the_days_of_each_worker(): void
    {
        $this->day('2026-12-21')->call('save', [$this->row($this->budi, self::PRESENT)]);
        $this->day('2026-12-22')->call('save', [$this->row($this->budi, ['status' => 'half_day', 'in' => null, 'out' => null, 'note' => null])]);

        $week = Livewire::actingAs($this->supervisor)->test(AttendanceWeek::class, ['project' => $this->project]);

        // The wage period runs from Sunday until Saturday unless the company sets another day.
        $this->assertSame(['2026-12-20', '2026-12-26'], [$week->viewData('from')->toDateString(), $week->viewData('until')->toDateString()]);
        $this->assertSame([$this->budi->id => 1.5], $week->viewData('totals')->all());
        $this->assertSame(
            ['Belum diisi', '1 hadir', '1 setengah hari', 'Belum diisi', 'Belum tiba', 'Belum tiba', 'Belum tiba'],
            array_map(fn ($day): string => $day->summary(), $week->viewData('days')),
        );

        $week->set('week', '2026-12-27')->assertSet('week', '2026-12-27');
        $this->assertSame('2026-12-27', $week->viewData('from')->toDateString());
        $week->set('week', 'ngawur')->assertOk();
    }

    public function test_the_week_starts_on_the_day_that_the_company_chose(): void
    {
        Setting::query()->create(['key' => 'workforce.payroll.week_start', 'value' => 1, 'effective_from' => '2026-01-01']);

        $week = Livewire::actingAs($this->supervisor)->test(AttendanceWeek::class, ['project' => $this->project]);

        $this->assertSame('2026-12-21', $week->viewData('from')->toDateString());
    }

    public function test_workers_join_and_leave_a_crew(): void
    {
        $siti = Worker::factory()->create(['name' => 'Siti']);

        Livewire::actingAs($this->supervisor)->test(CrewIndex::class, ['project' => $this->project])
            ->call('add')->assertHasErrors(['selected' => 'required'])
            ->set('selected', [$siti->id])->set('joined_on', '2026-12-21')->call('add')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('2026-12-21', $siti->crews()->sole()->joined_on->toDateString());

        $this->day()->call('save', [$this->row($siti, self::PRESENT)]);
        $crew = $siti->crews()->sole();
        $page = Livewire::actingAs($this->supervisor)->test(CrewIndex::class, ['project' => $this->project])->call('askToLeave', $crew->id);
        $page->set('left_on', '2026-12-22')->call('leave')->assertDispatched('toast', type: 'error');
        $page->set('left_on', '2026-12-23')->call('leave')->assertRedirect();
        $this->assertSame('2026-12-23', $crew->refresh()->left_on?->toDateString());

        // The day that was recorded still shows the worker, and the next one does not.
        $this->day()->assertSee('Siti');
        $this->travelTo('2026-12-24 09:00');
        $this->day('2026-12-24')->assertDontSee('Siti');

        // Coming back keeps the old start.
        app(ChangeCrew::class)->add($this->supervisor, $this->project, [$siti->id], today());
        $this->assertSame(['2026-12-21', null], [$crew->refresh()->joined_on->toDateString(), $crew->left_on]);
    }

    public function test_a_crew_is_changed_only_from_within_its_own_project(): void
    {
        $foreign = Project::factory()->withModules()->create();
        $member = Worker::factory()->onCrewOf($foreign)->create()->crews()->sole();

        $this->day(user: $this->supervisor)->assertOk();
        Livewire::actingAs($this->supervisor)->test(CrewIndex::class, ['project' => $this->project])
            ->call('askToLeave', $member->id)->call('leave')->assertNotFound();
        Livewire::actingAs($this->memberOf($this->project, DefaultRole::ProjectManager))->test(CrewIndex::class, ['project' => $this->project])
            ->set('selected', [Worker::factory()->create()->id])->call('add')->assertForbidden();

        $this->assertNull($member->refresh()->left_on);
        $this->assertDatabaseCount(ProjectWorker::class, 2);
    }
}
