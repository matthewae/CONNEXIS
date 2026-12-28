<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Actions\WithdrawApproval;
use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\AuditEntry;
use App\Core\Audit\Models\AuditLog;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Modules\Workforce\Actions\ChangeOvertime;
use App\Modules\Workforce\Actions\RecordAttendance;
use App\Modules\Workforce\Actions\RecordOvertimeHours;
use App\Modules\Workforce\Actions\RequestCorrection;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Livewire\OvertimeShow;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class OvertimeApprovalTest extends TestCase
{
    use PlansOvertime;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openProject();
    }

    private function show(OvertimeAssignment $overtime): Testable
    {
        return Livewire::actingAs($this->supervisor)->test(OvertimeShow::class, ['project' => $this->project, 'overtime' => $overtime]);
    }

    private function changeAttendance(Worker $worker, AttendanceEntry $entry): void
    {
        app(RecordAttendance::class)->handle($this->supervisor, $this->project, Carbon::parse(self::DATE), [
            new AttendanceChange($worker->id, Attendance::query()->whereBelongsTo($worker)->where('project_id', $this->project->id)->sole()->entry(), $entry),
        ]);
    }

    public function test_everyone_is_asked_before_the_overtime_is_submitted(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->pick($budi, $this->worker('Cici'));

        $this->show($overtime)->assertSee('Tinggal 2 dari 2 orang')
            ->call('accept', $this->candidate($overtime, $budi)->id)->assertSee('Tinggal 1 dari 2 orang')
            ->call('submitForApproval')->assertDispatched('toast', type: 'error', message: 'Catat dulu kesediaan semua orang, baru ajukan lemburnya.')
            ->call('accept', null)->assertSee('Semua bersedia. Ajukan')
            ->call('submitForApproval')->assertRedirect();

        $this->assertSame(OvertimeStatus::Pending, $overtime->refresh()->status);
        $this->assertSame(1, $this->manager->unreadNotifications()->count());
        $this->assertNotNull($this->candidate($overtime, $budi)->responded_at);
    }

    public function test_in_a_draw_the_next_reserve_takes_the_place_of_someone_who_does_not_join(): void
    {
        foreach (['Budi', 'Cici', 'Dedi', 'Eka'] as $name) {
            $this->worker($name);
        }

        $overtime = $this->draw(1);
        [$first, $second, $third] = $overtime->candidates()->with('worker')->orderBy('draw_rank')->get()->all();
        // The second one is taken by another plan in the meantime, so the third one is next.
        $this->pick($second->worker);

        $this->show($overtime)->call('askToDecline', $first->id)->call('decline')->assertHasErrors('decline_reason')
            ->set('decline_reason', 'Ada acara keluarga')->call('decline')->assertHasNoErrors()
            ->assertSee("Digantikan {$third->worker->name}");

        $this->assertSame([OvertimeCandidateStatus::Declined, 'Ada acara keluarga', $third->id], [$first->refresh()->status, $first->note, $first->replaced_by_id]);
        $this->assertSame([OvertimeCandidateStatus::Reserve, OvertimeCandidateStatus::Selected], [$second->refresh()->status, $third->refresh()->status]);
        $log = AuditLog::query()->where('action', 'declined')->sole();
        $this->assertSame([[$first->worker->auditLabel()], [$third->worker->auditLabel()], 'Ada acara keluarga'], [$log->before['workers'] ?? null, $log->after['workers'] ?? null, $log->note]);
        $this->assertSame('Mengeluarkan pekerja dari lembur', (new AuditEntry($log))->sentence());
    }

    public function test_a_draw_is_never_changed_by_hand(): void
    {
        $this->worker('Budi');
        $overtime = $this->draw(1);

        $this->expectExceptionMessage('hanya bisa berubah lewat urutan undiannya');
        app(ChangeOvertime::class)->add($this->supervisor, $overtime, $this->worker('Cici')->id);
    }

    public function test_someone_who_said_no_is_not_drawn_again_that_day(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->draw(1);
        app(ChangeOvertime::class)->decline($this->supervisor, $overtime, $this->candidate($overtime, $budi)->id, 'Sakit pinggang');
        app(ChangeOvertime::class)->cancel($this->supervisor, $overtime, 'Tidak ada yang bersedia');
        $cici = $this->worker('Cici');

        $second = $this->draw(1);

        $this->assertSame([$cici->id], $second->candidates()->pluck('worker_id')->all());
        // The approver sees that there was a draw before.
        Livewire::actingAs($this->manager)->test(OvertimeShow::class, ['project' => $this->project, 'overtime' => $second])
            ->assertSee('Lembur lain pada tanggal ini')->assertSee($overtime->number)->assertSee('Dibatalkan');
    }

    public function test_a_picked_list_takes_a_replacement_and_more_people(): void
    {
        $budi = $this->worker('Budi');
        $cici = $this->worker('Cici');
        $dedi = $this->worker('Dedi');
        $overtime = $this->pick($budi);

        $this->show($overtime)->assertDontSee('Hasil undian')
            ->call('askToDecline', $this->candidate($overtime, $budi)->id)
            ->set('decline_reason', 'Pulang kampung')->set('replacement_id', (string) $cici->id)->call('decline')->assertHasNoErrors()
            ->call('addWorker')->assertHasErrors('worker_id')
            ->set('worker_id', (string) $dedi->id)->call('addWorker')->assertHasNoErrors()
            // Budi can stay after all.
            ->set('worker_id', (string) $budi->id)->call('addWorker')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(['Budi', 'Cici', 'Dedi'], $overtime->crew()->with('worker')->get()->pluck('worker.name')->all());
        $this->assertSame([OvertimeCandidateStatus::Selected, null, null], [$this->candidate($overtime, $budi)->status, $this->candidate($overtime, $budi)->note, $this->candidate($overtime, $budi)->replaced_by_id]);
    }

    public function test_a_longer_plan_is_asked_again(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->pick($budi);
        app(ChangeOvertime::class)->accept($this->supervisor, $overtime);

        $this->show($overtime)->set('until', '17')->set('purpose', 'Plester dinding')->call('reschedule')->assertHasNoErrors();
        $this->assertSame(['17:00', 'Plester dinding'], [$overtime->refresh()->planned_end, $overtime->purpose]);
        $this->assertSame(OvertimeCandidateStatus::Accepted, $this->candidate($overtime, $budi)->status);

        $this->show($overtime)->set('until', '17.30')->call('reschedule')->assertHasNoErrors();
        $this->assertSame(OvertimeCandidateStatus::Selected, $this->candidate($overtime, $budi)->status);

        $this->show($overtime)->set('until', '18.30')->call('reschedule')->assertDispatched('toast', type: 'error');
        $this->show($overtime)->set('until', '16.00')->call('reschedule')->assertDispatched('toast', type: 'error');
        $this->assertSame('17:30', $overtime->refresh()->planned_end);
    }

    public function test_the_supervisor_cannot_approve_the_own_plan(): void
    {
        $overtime = $this->pick($this->worker('Budi'));
        app(ChangeOvertime::class)->accept($this->supervisor, $overtime);
        app(ChangeOvertime::class)->submit($this->supervisor, $overtime);

        $this->expectException(AuthorizationException::class);
        app(DecideApproval::class)->approve($this->supervisor, $this->request($overtime)->id, 1);
    }

    public function test_a_submitted_plan_stands_still_until_it_is_withdrawn_or_rejected(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->pick($budi);
        app(ChangeOvertime::class)->accept($this->supervisor, $overtime);
        app(ChangeOvertime::class)->submit($this->supervisor, $overtime);

        $this->show($overtime)->assertDontSee('Ubah rencana')
            ->call('askToDecline', $this->candidate($overtime, $budi)->id)->set('decline_reason', 'Berubah pikiran')->call('decline')->assertDispatched('toast', type: 'error')
            ->set('cancel_reason', 'Hujan')->call('cancel')->assertDispatched('toast', type: 'error', message: 'Tarik pengajuannya dulu sebelum membatalkan lembur.');

        app(WithdrawApproval::class)->handle($this->supervisor, $this->request($overtime)->id);
        $this->assertSame(OvertimeStatus::Draft, $overtime->refresh()->status);

        app(ChangeOvertime::class)->submit($this->supervisor, $overtime);
        app(DecideApproval::class)->reject($this->manager, $this->request($overtime)->id, 1, 'Cukup sampai 17.00');
        $this->assertSame(OvertimeStatus::Rejected, $overtime->refresh()->status);
        $this->show($overtime)->assertSee('Ubah rencana')->set('until', '17.00')->call('reschedule')->call('submitForApproval')->assertHasNoErrors();
        $this->assertSame(OvertimeStatus::Pending, $overtime->refresh()->status);
    }

    public function test_only_the_hours_that_were_worked_are_recorded(): void
    {
        $budi = $this->worker('Budi');
        $cici = $this->worker('Cici');
        $overtime = $this->approved($this->pick($budi, $cici));
        $this->travelTo(self::DATE.' 18:05');
        [$first, $second] = [$this->candidate($overtime, $budi)->id, $this->candidate($overtime, $cici)->id];

        $this->show($overtime)->assertSee('Isi jam pekerja benar-benar selesai')
            ->set("ends.{$first}", '17.30')->call('saveHours')->assertHasErrors("ends.{$second}")
            ->set("skipped.{$second}", true)->call('saveHours')->assertHasNoErrors()->assertRedirect();

        $this->assertSame(OvertimeStatus::Completed, $overtime->refresh()->status);
        $this->assertSame([['17:30', 90], [null, 0]], $overtime->crew->map(fn (OvertimeCandidate $candidate): array => [$candidate->ended_at, $candidate->minutes])->all());
        $this->assertSame(['Budi: 16.00 sampai 17.30 (1 jam 30 menit)', 'Cici: Tidak jadi lembur'], AuditLog::query()->where('action', 'hours_recorded')->sole()->after['overtime_hours'] ?? null);

        $this->show($overtime)->assertSee('1 jam 30 menit')->call('$set', 'editing_hours', true)->assertSet("ends.{$first}", '17.30')
            ->set("ends.{$first}", '18')->call('saveHours')->assertHasNoErrors();
        $this->assertSame(120, $this->candidate($overtime, $budi)->minutes);
        $this->assertSame(['Budi: 16.00 sampai 17.30 (1 jam 30 menit)'], AuditLog::query()->where('action', 'hours_recorded')->latest('id')->first()->before['overtime_hours'] ?? null);
    }

    public function test_hours_stay_within_what_was_approved_and_what_has_happened(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->approved($this->pick($budi));
        $id = $this->candidate($overtime, $budi)->id;

        $this->travelTo(self::DATE.' 17:00');
        $this->show($overtime)->set("ends.{$id}", '17.30')->call('saveHours')->assertDispatched('toast', type: 'error', message: 'Sekarang belum 17.30. Isi jam selesai setelah pekerja pulang.');

        $this->travelTo(self::DATE.' 19:00');
        $this->show($overtime)->set("ends.{$id}", '18.30')->call('saveHours')->assertDispatched('toast', type: 'error', message: 'Jam selesai Budi melewati 18.00, batas yang disetujui.');
        $this->show($overtime)->set("ends.{$id}", '16.00')->call('saveHours')->assertDispatched('toast', type: 'error');

        $this->assertSame([OvertimeStatus::Approved, null], [$overtime->refresh()->status, $this->candidate($overtime, $budi)->minutes]);
    }

    public function test_hours_wait_for_the_approval(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->pick($budi);
        $this->travelTo(self::DATE.' 19:00');

        $this->expectExceptionMessage('setelah lemburnya disetujui');
        app(RecordOvertimeHours::class)->handle($this->supervisor, $overtime, [$this->candidate($overtime, $budi)->id => '18:00']);
    }

    public function test_attendance_does_not_take_away_the_day_under_an_overtime(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->approved($this->pick($budi));

        try {
            $this->changeAttendance($budi, new AttendanceEntry(AttendanceStatus::Absent));
            $this->fail('The attendance changed under the overtime.');
        } catch (BusinessRuleViolation $e) {
            $this->assertStringContainsString($overtime->number, $e->getMessage());
        }

        // Another note or another end of the day changes nothing about the overtime.
        $this->changeAttendance($budi, new AttendanceEntry(AttendanceStatus::Present, '08:10', '18:00', 'Datang terlambat'));

        $this->travelTo(self::DATE.' 19:00');
        app(RecordOvertimeHours::class)->handle($this->supervisor, $overtime, [$this->candidate($overtime, $budi)->id => null]);
        $this->changeAttendance($budi, new AttendanceEntry(AttendanceStatus::HalfDay, '08:10', '12:00'));

        $this->expectExceptionMessage('Jam lembur Budi tidak bisa diisi. Hadir setengah hari.');
        app(RecordOvertimeHours::class)->handle($this->supervisor, $overtime, [$this->candidate($overtime, $budi)->id => '18:00']);
    }

    public function test_a_correction_that_takes_away_the_day_is_not_approved(): void
    {
        $budi = $this->worker('Budi');
        $entry = Attendance::query()->whereBelongsTo($budi)->sole()->entry();
        $this->travelTo('2026-12-28 09:00');
        $correction = app(RequestCorrection::class)->handle($this->supervisor, $this->project, Carbon::parse(self::DATE), [
            new AttendanceChange($budi->id, $entry, new AttendanceEntry(AttendanceStatus::Absent)),
        ], 'Salah catat');
        $overtime = $this->pick($budi);
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $correction)->sole();

        try {
            app(DecideApproval::class)->approve($this->manager, $request->id, 1);
            $this->fail('The correction changed the attendance under the overtime.');
        } catch (BusinessRuleViolation $e) {
            $this->assertStringContainsString($overtime->number, $e->getMessage());
        }

        $this->assertSame(AttendanceStatus::Present, Attendance::query()->whereBelongsTo($budi)->sole()->status);
        $this->assertSame(ApprovalStatus::Pending, $request->refresh()->status);
    }

    public function test_someone_who_did_not_stay_may_join_another_overtime(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->approved($this->pick($budi));
        $this->travelTo(self::DATE.' 19:00');
        app(RecordOvertimeHours::class)->handle($this->supervisor, $overtime, [$this->candidate($overtime, $budi)->id => null]);

        $this->approved($this->pick($budi));

        $this->expectExceptionMessage('Budi sudah masuk lembur lain');
        app(RecordOvertimeHours::class)->handle($this->supervisor, $overtime, [$this->candidate($overtime, $budi)->id => '18:00']);
    }

    public function test_an_approved_overtime_can_be_cancelled_until_the_hours_are_recorded(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->approved($this->pick($budi));

        $this->show($overtime)->call('cancel')->assertHasErrors('cancel_reason')->set('cancel_reason', 'Hujan')->call('cancel')->assertRedirect();
        $this->assertSame(OvertimeStatus::Cancelled, $overtime->refresh()->status);
        $this->assertSame('Hujan', AuditLog::query()->where('action', 'voided')->sole()->note);

        // Budi is free again.
        $second = $this->approved($this->pick($budi));
        $this->travelTo(self::DATE.' 19:00');
        app(RecordOvertimeHours::class)->handle($this->supervisor, $second, [$this->candidate($second, $budi)->id => '18:00']);
        $this->show($second)->set('cancel_reason', 'Hujan')->call('cancel')->assertDispatched('toast', type: 'error');
        $this->assertSame(OvertimeStatus::Completed, $second->refresh()->status);
    }

    public function test_a_changed_draw_does_not_go_unnoticed(): void
    {
        $this->worker('Budi');
        $this->worker('Cici');
        $overtime = $this->draw(1);
        $this->show($overtime)->assertSee('Cocok saat diundi ulang');

        // Someone swaps the places in the database.
        [$first, $second] = $overtime->candidates()->orderBy('draw_rank')->get()->all();
        $first->update(['draw_rank' => 2]);
        $second->update(['draw_rank' => 1]);

        $this->show($overtime)->assertSee('Tidak cocok saat diundi ulang');
    }

    public function test_people_without_the_permission_change_nothing(): void
    {
        $budi = $this->worker('Budi');
        $overtime = $this->pick($budi);
        $finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);

        Livewire::actingAs($finance)->test(OvertimeShow::class, ['project' => $this->project, 'overtime' => $overtime])
            ->assertSee('Budi')->assertDontSee('Ajukan persetujuan')->assertDontSee('Batalkan lembur ini')
            ->call('accept', null)->assertForbidden();

        $this->assertSame(OvertimeCandidateStatus::Selected, $this->candidate($overtime, $budi)->status);
    }

    public function test_an_overtime_opens_only_in_its_own_project(): void
    {
        $overtime = $this->pick($this->worker('Budi'));
        $other = Project::factory()->withModules()->create();

        $this->actingAs($this->supervisor)->get(route('workforce.overtime.show', [$this->project, $overtime]))->assertOk();
        $this->actingAs($this->memberOf($other, DefaultRole::SiteSupervisor))->get(route('workforce.overtime.show', [$other, $overtime]))->assertNotFound();
    }

    public function test_the_attendance_page_shows_the_overtime_of_the_day(): void
    {
        $this->pick($this->worker('Budi'));

        $this->actingAs($this->supervisor)->get(route('workforce.attendance.day', [$this->project, self::DATE]))->assertOk()->assertSee('Cor kolom')->assertSee('Atur lembur');
        $this->actingAs($this->manager)->get(route('workforce.attendance.day', [$this->project, self::DATE]))->assertOk()->assertSee('Cor kolom')->assertDontSee('Atur lembur');
    }
}
