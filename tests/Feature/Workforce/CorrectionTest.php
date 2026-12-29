<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Actions\WithdrawApproval;
use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\Models\AuditLog;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Models\Setting;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Livewire\AttendanceDay;
use App\Modules\Workforce\Livewire\CorrectionShow;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\Worker;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class CorrectionTest extends TestCase
{
    private const PRESENT = ['status' => 'present', 'in' => '08:00', 'out' => '16:00', 'note' => null];

    private const ABSENT = ['status' => 'absent', 'in' => null, 'out' => null, 'note' => null];

    /** A Saturday. It may be changed directly until Monday. */
    private const DATE = '2026-12-19';

    private Project $project;

    private User $supervisor;

    private User $manager;

    private Worker $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse(self::DATE.' 17:00'));
        $this->project = Project::factory()->withModules()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->budi = Worker::factory()->onCrewOf($this->project)->create(['name' => 'Budi']);
        $this->day()->call('save', [['id' => $this->budi->id, 'before' => null, 'after' => self::ABSENT]]);
        $this->travelTo(Carbon::parse('2026-12-22 09:00'));
    }

    private function day(): Testable
    {
        return Livewire::actingAs($this->supervisor)->test(AttendanceDay::class, ['project' => $this->project, 'date' => self::DATE]);
    }

    /**
     * @return array{id: int, before: array<string, ?string>, after: array<string, ?string>}
     */
    private function change(): array
    {
        return ['id' => $this->budi->id, 'before' => self::ABSENT, 'after' => self::PRESENT];
    }

    private function requested(): AttendanceCorrection
    {
        $this->day()->call('requestCorrection', [$this->change()], 'Budi lupa dicatat')->assertRedirect();

        return AttendanceCorrection::query()->latest('id')->firstOrFail();
    }

    private function request(AttendanceCorrection $correction): ApprovalRequest
    {
        return ApprovalRequest::query()->whereMorphedTo('approvable', $correction)->sole();
    }

    public function test_attendance_closes_for_direct_changes_after_the_configured_days(): void
    {
        $this->travelTo('2026-12-21 23:00');
        $this->day()->assertSee('Simpan absensi');

        $this->travelTo('2026-12-22 00:01');
        $this->day()->assertDontSee('Simpan absensi')->assertSee('Ajukan koreksi')
            ->call('save', [$this->change()])->assertDispatched('toast', type: 'error');
        $this->assertSame('0.00', Attendance::query()->sole()->day_fraction);

        Setting::query()->create(['key' => 'workforce.attendance.edit_days', 'project_id' => $this->project->id, 'value' => 7, 'effective_from' => '2026-12-01']);
        $this->app->forgetScopedInstances();
        $this->day()->assertSee('Simpan absensi');
    }

    public function test_a_correction_changes_attendance_only_after_approval(): void
    {
        $correction = $this->requested();
        $this->assertSame('0.00', Attendance::query()->sole()->day_fraction);
        $this->assertSame(1, $this->manager->unreadNotifications()->count());
        Livewire::actingAs($this->manager)->test(CorrectionShow::class, ['project' => $this->project, 'correction' => $correction])
            ->assertSee('Budi lupa dicatat')->assertSee('Alpa')->assertSee('08.00 sampai 16.00');

        app(DecideApproval::class)->approve($this->manager, $this->request($correction)->id, 1);

        $this->assertSame(ApprovalStatus::Approved, $correction->refresh()->status);
        $this->assertSame(['1.00', '08:00'], [Attendance::query()->sole()->day_fraction, Attendance::query()->sole()->checked_in_at]);
        $log = AuditLog::query()->where('action', 'corrected')->sole();
        $this->assertSame([["Alpa: Budi ({$this->budi->code})"], ["Hadir, 08.00 sampai 16.00: Budi ({$this->budi->code})"], 'Budi lupa dicatat'], [$log->before['attendance'] ?? null, $log->after['attendance'] ?? null, $log->note]);
    }

    public function test_a_rejected_correction_changes_nothing_and_may_be_asked_again(): void
    {
        $correction = $this->requested();
        app(DecideApproval::class)->reject($this->manager, $this->request($correction)->id, 1, 'Tidak ada di foto');

        $this->assertSame(ApprovalStatus::Rejected, $correction->refresh()->status);
        $this->assertSame('0.00', Attendance::query()->sole()->day_fraction);
        $this->assertNotSame($correction->id, $this->requested()->id);
    }

    public function test_a_withdrawn_correction_makes_room_for_a_better_one(): void
    {
        $correction = $this->requested();
        app(WithdrawApproval::class)->handle($this->supervisor, $this->request($correction)->id);

        $this->assertSame(ApprovalStatus::Withdrawn, $correction->refresh()->status);
        $this->assertSame('0.00', Attendance::query()->sole()->day_fraction);
        $this->day()->assertSee('Ajukan koreksi');
    }

    public function test_one_correction_per_day_waits_at_a_time(): void
    {
        $this->requested();

        $this->day()->assertSee('menunggu persetujuan')->assertDontSee('Ajukan koreksi')
            ->call('requestCorrection', [$this->change()], 'Sekali lagi')->assertDispatched('toast', type: 'error');

        $this->assertDatabaseCount(AttendanceCorrection::class, 1);
    }

    public function test_a_correction_needs_a_reason_and_a_real_change(): void
    {
        $this->day()->call('requestCorrection', [$this->change()], '  ')
            ->assertReturned(['errors' => [], 'reason' => 'Tulis alasannya, paling panjang 300 huruf.']);
        $this->day()->call('requestCorrection', [['id' => $this->budi->id, 'before' => self::ABSENT, 'after' => self::ABSENT]], 'Alasan')
            ->assertDispatched('toast', type: 'error', message: 'Belum ada absensi yang diubah.');

        $this->assertDatabaseEmpty(AttendanceCorrection::class);
    }

    public function test_open_days_are_changed_directly_instead_of_by_correction(): void
    {
        $this->travelTo('2026-12-20 09:00');

        $this->day()->call('requestCorrection', [$this->change()], 'Alasan')->assertDispatched('toast', type: 'error');

        $this->assertDatabaseEmpty(AttendanceCorrection::class);
    }

    public function test_the_requester_cannot_approve_the_own_correction(): void
    {
        $correction = $this->requested();

        try {
            app(DecideApproval::class)->approve($this->supervisor, $this->request($correction)->id, 1);
            $this->fail('A supervisor approved the own correction.');
        } catch (AuthorizationException) {
            $this->assertSame(ApprovalStatus::Pending, $correction->refresh()->status);
        }
    }

    public function test_an_outdated_correction_is_not_approved(): void
    {
        $correction = $this->requested();
        Attendance::query()->sole()->update(['note' => 'Diubah sementara itu']);

        try {
            app(DecideApproval::class)->approve($this->manager, $this->request($correction)->id, 1);
            $this->fail('The correction overwrote a newer record.');
        } catch (BusinessRuleViolation) {
            $this->assertSame([ApprovalStatus::Pending, ApprovalStatus::Pending], [$correction->refresh()->status, $this->request($correction)->status]);
            $this->assertSame('0.00', Attendance::query()->sole()->day_fraction);
        }
    }

    public function test_a_correction_opens_only_in_its_own_project(): void
    {
        $correction = $this->requested();
        $other = Project::factory()->withModules()->create();

        $this->actingAs($this->supervisor)->get(route('workforce.corrections.show', [$this->project, $correction]))->assertOk();
        $this->actingAs($this->memberOf($other, DefaultRole::ProjectManager))->get(route('workforce.corrections.show', [$other, $correction]))->assertNotFound();
    }
}
