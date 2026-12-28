<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Actions\WithdrawApproval;
use App\Core\Audit\Models\AuditLog;
use App\Core\Costing\Models\CostEntry;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Actions\AttendanceWriter;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\PayPayslips;
use App\Modules\Workforce\Actions\RecordOvertimeHours;
use App\Modules\Workforce\AdjustmentKind;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Livewire\HolidayIndex;
use App\Modules\Workforce\Livewire\PayrollIndex;
use App\Modules\Workforce\Livewire\PayrollShow;
use App\Modules\Workforce\Livewire\PayslipShow;
use App\Modules\Workforce\Livewire\WorkerShow;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\CashAdvanceRepayment;
use App\Modules\Workforce\Models\Holiday;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\PayrollStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use PaysWages;

    private Worker $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openProject();
        $this->budi = $this->mason();
    }

    private function show(PayrollPeriod $period, ?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->clerk)->test(PayrollShow::class, ['project' => $this->project, 'period' => $period]);
    }

    private function slipPage(PayrollPeriod $period, Worker $worker, ?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->clerk)->test(PayslipShow::class, ['project' => $this->project, 'period' => $period, 'worker' => $worker]);
    }

    public function test_from_the_list_to_the_payment(): void
    {
        $cici = $this->mason('Cici', '120000');
        $this->attendWeek($this->budi);
        $this->attendWeek($cici);
        $advance = $this->advance($this->budi, '600000');

        Livewire::actingAs($this->clerk)->test(PayrollIndex::class, ['project' => $this->project])
            ->assertSee('Belum dibuat')->assertSee('2 pekerja punya absensi')
            ->call('open', self::MONDAY)->assertRedirect();
        $period = PayrollPeriod::query()->sole();
        $this->assertSame(0, Payslip::query()->count());

        $this->show($period)->assertSee('Rp1.620.000')->assertSee('Rp1.350.000')
            ->call('submitForApproval', $this->sheet($period)->fingerprint())->assertRedirect();
        $this->assertSame([PayrollStatus::Pending, 2], [$period->refresh()->status, $period->payslips()->count()]);
        $this->assertSame('330000.00', (string) $advance->refresh()->outstanding());

        $this->approve($period, $this->manager);
        $this->assertSame([PayrollStatus::Pending, 0], [$period->refresh()->status, CostEntry::query()->count()]);
        app(DecideApproval::class)->approve($this->finance, $this->requestOf($period)->id, 2);
        $this->assertSame(PayrollStatus::Approved, $period->refresh()->status);

        $budiSlip = $period->payslips()->whereBelongsTo($this->budi)->sole();
        $this->show($period, $this->finance)->assertSee('Uang yang disiapkan')
            ->set('selected', [(string) $budiSlip->id])->set('paid_on', '2026-12-26')->call('pay')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(['2026-12-26', $this->finance->id], [$budiSlip->refresh()->paid_on?->toDateString(), $budiSlip->paid_by]);
        Livewire::actingAs($this->clerk)->test(PayrollIndex::class, ['project' => $this->project])->assertSee('1 dari 2 sudah dibayar')->assertDontSee('Belum dibuat');

        $this->show($period)->call('pay')->assertRedirect();
        Livewire::actingAs($this->clerk)->test(PayrollIndex::class, ['project' => $this->project])->assertSee('Sudah dibayar')->assertSee('Rp1.350.000');
        $this->assertSame(['created', 'calculated', 'paid', 'paid'], AuditLog::query()->where('subject_type', 'payroll_period')->whereIn('action', ['created', 'calculated', 'paid'])->orderBy('id')->pluck('action')->all());
    }

    public function test_approved_wages_become_a_cost_of_the_project_without_names(): void
    {
        $cici = $this->mason('Cici', '120000');
        $this->attend($this->budi, '2026-12-21');
        $this->attend($cici, '2026-12-21');
        $this->overtime($this->budi, '2026-12-21', 60);
        $period = $this->period();
        $change = app(ChangePayroll::class);
        $change->adjust($this->clerk, $period, $this->budi->id, AdjustmentKind::Addition, '50000', 'Uang makan Budi');
        $change->adjust($this->clerk, $period, $cici->id, AdjustmentKind::Overpayment, '20000', 'Salah hitung');
        $change->adjust($this->clerk, $period, $cici->id, AdjustmentKind::Deduction, '10000', 'Iuran');
        $this->approved($period);

        $this->assertEqualsCanonicalizing([
            ['Tukang batu, hari kerja', '2.0000', '270000.00', true],
            ['Tukang batu, jam lembur', '1.0000', '32514.00', true],
            ['Tambahan upah', '1.0000', '50000.00', false],
            ['Kelebihan bayar upah yang ditarik kembali', '-1.0000', '-20000.00', false],
        ], CostEntry::query()->get()->map(fn (CostEntry $cost): array => [$cost->description, $cost->quantity, $cost->total_cost, $cost->is_chargeable])->all());
        $this->assertSame(['2026-12-26'], CostEntry::query()->get()->map(fn (CostEntry $cost): string => $cost->occurred_on->toDateString())->unique()->all());
    }

    public function test_amounts_that_changed_since_the_page_was_opened_are_not_submitted(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $period = $this->period();
        $page = $this->show($period);
        $seen = $this->sheet($period)->fingerprint();
        $this->attend($this->budi, '2026-12-22');

        $page->call('submitForApproval', $seen)->assertDispatched('toast', type: 'error', message: 'Absensi, lembur, atau kasbon baru saja berubah, jadi jumlahnya lain. Muat ulang halaman dan periksa sekali lagi.');
        $this->assertSame([PayrollStatus::Draft, 0], [$period->refresh()->status, Payslip::query()->count()]);
    }

    public function test_a_period_is_submitted_after_its_last_day_and_not_empty(): void
    {
        $period = $this->period();
        $this->attend($this->budi, '2026-12-21');
        $this->travelTo(Carbon::parse('2026-12-25 17:00'));
        $this->show($period)->assertSee('Periode ini belum selesai');

        try {
            $this->submitted($period);
            $this->fail('The period was submitted too early.');
        } catch (BusinessRuleViolation $exception) {
            $this->assertStringContainsString('26 Desember 2026', $exception->getMessage());
        }

        $this->travelTo(Carbon::parse(self::SATURDAY.' 18:00'));
        Attendance::query()->delete();
        $this->expectExceptionMessage('Belum ada upah yang bisa dibayar');
        $this->submitted($period);
    }

    public function test_paid_days_and_overtime_cannot_change_until_the_period_is_withdrawn(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $day = $this->attend($this->budi, '2026-12-22');
        $overtime = $this->overtime($this->budi, '2026-12-21', 60);
        $advance = $this->advance($this->budi, '100000');
        $period = $this->submitted($this->period());
        $slipId = $period->payslips()->sole()->id;
        $this->assertSame([$slipId, $slipId], [$day->refresh()->payslip_id, $overtime->refresh()->payslip_id]);

        $halfDay = [new AttendanceChange($this->budi->id, $day->entry(), new AttendanceEntry(AttendanceStatus::HalfDay))];
        $changes = [
            fn () => app(AttendanceWriter::class)->write($this->clerk, $this->project, Carbon::parse('2026-12-22'), $halfDay, 'recorded'),
            fn () => app(RecordOvertimeHours::class)->handle($this->supervisor, $overtime->assignment, [$overtime->id => '16:30']),
        ];

        foreach ($changes as $change) {
            try {
                $change();
                $this->fail('A paid day was changed.');
            } catch (BusinessRuleViolation $exception) {
                $this->assertStringContainsString('sudah masuk slip upah Budi', $exception->getMessage());
            }
        }

        app(WithdrawApproval::class)->handle($this->clerk, $this->requestOf($period)->id);

        $this->assertSame([PayrollStatus::Draft, 0, 0], [$period->refresh()->status, Payslip::query()->count(), CashAdvanceRepayment::query()->count()]);
        $this->assertSame([null, null], [$day->refresh()->payslip_id, $overtime->refresh()->payslip_id]);
        $this->assertSame('100000.00', (string) $advance->refresh()->outstanding());
        array_walk($changes, fn (callable $change) => $change());
        $this->assertSame(['0.50', 30], [$day->refresh()->day_fraction, $overtime->refresh()->minutes]);
    }

    public function test_a_rejected_period_can_be_corrected_and_submitted_again(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $period = $this->submitted($this->period());
        app(DecideApproval::class)->reject($this->manager, $this->requestOf($period)->id, 1, 'Absensi Selasa belum masuk');
        $this->assertSame([PayrollStatus::Rejected, 0], [$period->refresh()->status, Payslip::query()->count()]);
        $this->show($period)->assertSee('Absensi Selasa belum masuk');

        $this->attend($this->budi, '2026-12-22');
        $this->approved($period);

        $this->assertSame('300000.00', $period->payslips()->sole()->attendance_earnings);
    }

    public function test_cancelling_an_approved_period_takes_everything_back(): void
    {
        $this->attendWeek($this->budi);
        $advance = $this->advance($this->budi, '600000');
        $period = $this->approved($this->period());

        $this->show($period)->assertDontSee('Batalkan periode ini');
        $this->show($period, $this->finance)->assertSee('Batalkan periode ini')->call('cancel')->assertHasErrors('cancel_reason')
            ->set('cancel_reason', 'Tarif salah')->call('cancel')->assertRedirect();

        $this->assertSame(PayrollStatus::Cancelled, $period->refresh()->status);
        $this->assertEquals(0, CostEntry::query()->sum('total_cost'));
        $this->assertSame('600000.00', (string) $advance->refresh()->outstanding());
        $this->assertSame(1, $period->payslips()->count());
        $this->show($period)->assertSee('Dibatalkan')->assertSee('Budi');

        // The week can be calculated once more.
        $again = $this->approved($this->period());
        $this->assertSame('630000.00', $again->payslips()->sole()->net_pay);
    }

    public function test_a_period_with_a_paid_worker_cannot_be_cancelled_until_the_payment_is_undone(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $period = $this->approved($this->period());
        $slip = $period->payslips()->sole();
        app(PayPayslips::class)->handle($this->clerk, $period, [$slip->id], today());

        try {
            app(ChangePayroll::class)->cancel($this->finance, $period, 'Salah');
            $this->fail('A paid period was cancelled.');
        } catch (BusinessRuleViolation $exception) {
            $this->assertStringContainsString('sudah dibayar', $exception->getMessage());
        }

        $this->slipPage($period, $this->budi)->assertSee('Dibayar 26 Des 2026')->call('undoPayment', $slip->id)->assertHasErrors('undo_reason')
            ->set('undo_reason', 'Belum diambil')->call('undoPayment', $slip->id)->assertRedirect();
        $this->assertNull($slip->refresh()->paid_on);
        app(ChangePayroll::class)->cancel($this->finance, $period, 'Salah');
        $this->assertSame(PayrollStatus::Cancelled, $period->refresh()->status);
        $this->expectExceptionMessage('Periode ini sudah dibatalkan.');
        app(ChangePayroll::class)->cancel($this->finance, $period, 'Salah');
    }

    public function test_nobody_is_paid_twice_or_before_the_approval(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $period = $this->submitted($this->period());
        $slip = $period->payslips()->sole();
        $pay = fn () => app(PayPayslips::class)->handle($this->clerk, $period, [$slip->id], today());
        $messages = [];

        foreach (range(1, 3) as $attempt) {
            try {
                $pay();
                $messages[] = 'paid';
            } catch (BusinessRuleViolation $exception) {
                $messages[] = $exception->getMessage();
            }

            if ($attempt === 1) {
                $this->approve($period, $this->manager, $this->finance);
            }
        }

        $this->assertSame(['Upah baru bisa dibayar setelah periodenya disetujui.', 'paid', 'Salah satu upah ini sudah tercatat dibayar. Muat ulang halaman.'], $messages);
    }

    public function test_a_cash_advance_of_two_projects_is_not_deducted_twice(): void
    {
        [$other, , $manager, $finance] = $this->team();
        $this->budi->crews()->create(['project_id' => $other->id, 'joined_on' => '2026-01-01']);
        $this->attendWeek($this->budi);
        $this->attend($this->budi, '2026-12-20', project: $other);
        $advance = $this->advance($this->budi, '300000');

        $first = $this->submitted($this->period());
        $second = $this->period(project: $other);
        $this->assertSame('30000.00', $this->slip($second, $this->budi)->cash_advance_deduction);
        $this->approve($first, $this->manager, $this->finance);
        $this->approve($this->submitted($second), $manager, $finance);

        $this->assertTrue($advance->refresh()->isSettled());
        $this->slipPage($first, $this->budi)->assertSee($advance->number);
        Livewire::actingAs($manager)->test(PayslipShow::class, ['project' => $other, 'period' => $second->refresh(), 'worker' => $this->budi])
            ->assertSee('kasbon di proyek lain')->assertDontSee($advance->number);
    }

    public function test_the_payslip_explains_every_amount(): void
    {
        $this->attendWeek($this->budi);
        $this->overtime($this->budi, '2026-12-22', 60);
        $this->advance($this->budi, '600000');
        $period = $this->period();

        $this->slipPage($period, $this->budi)
            ->assertSee('6 hari x Rp150.000')->assertSee('1 jam x 1,5 x Rp21.676,30')->assertSee('Rp932.514')
            ->assertSee('Batas potongan, 30% dari pendapatan')->assertSee('Rp279.754')->assertSee('Rp320.246')
            ->set('kind', AdjustmentKind::Addition->value)->set('amount', '50.000')->set('note', 'Uang makan')->call('adjust')->assertHasNoErrors()
            ->assertSee('Uang makan')->assertSee('Rp982.514')
            ->call('removeAdjustment', $period->adjustments()->sole()->id)->assertSee('Rp932.514');
    }

    public function test_a_worker_who_did_not_work_can_receive_what_was_forgotten(): void
    {
        $cici = $this->mason('Cici');
        $this->attend($this->budi, '2026-12-21');
        $period = $this->period();

        $this->show($period)->assertSee('Pekerja lain')->call('openWorker')->assertHasErrors('other_worker_id')
            ->set('other_worker_id', (string) $cici->id)->call('openWorker')->assertRedirect(route('workforce.payroll.payslip', [$this->project, $period, $cici]));
        $this->slipPage($period, $cici)->assertSee('Belum ada upah')
            ->set('amount', '75.000')->set('note', 'Kurang bayar minggu lalu')->call('adjust')->assertHasNoErrors()->assertSee('Rp75.000');

        $this->assertSame('75000.00', $this->slip($period, $cici)->net_pay);
    }

    public function test_the_page_lists_what_is_still_missing(): void
    {
        $this->mason('Dedi');
        $this->attend($this->budi, '2026-12-21');
        $this->overtime($this->budi, '2026-12-21', 60)->assignment()->update(['status' => 'approved']);

        // Budi misses 5 of the 6 working days and Dedi all 6. Sunday does not count.
        $this->show($this->period())->assertSee('11 absensi pada hari kerja belum diisi')->assertSee('Buka absensi 21 Des')->assertSee('1 lembur belum selesai diurus');
    }

    public function test_only_people_with_the_right_permission_change_wages(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $period = $this->period();
        $this->show($period, $this->supervisor)->assertSee('Rp150.000')->assertDontSee('Ajukan persetujuan')->assertDontSee('Batalkan periode ini');
        $this->slipPage($period, $this->budi, $this->supervisor)->assertDontSee('Tambahkan');

        foreach ([
            fn () => app(ChangePayroll::class)->submit($this->supervisor, $period, $this->sheet($period)->fingerprint()),
            fn () => app(ChangePayroll::class)->adjust($this->manager, $period, $this->budi->id, AdjustmentKind::Addition, '1000', 'Bonus'),
            fn () => app(ChangePayroll::class)->cancel($this->supervisor, $period, 'Salah'),
        ] as $change) {
            try {
                $change();
                $this->fail('Someone changed wages without permission.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $buyer = $this->memberOf($this->project, DefaultRole::ProcurementOfficer);
        foreach (['workforce.payroll.index' => [$this->project], 'workforce.payroll.show' => [$this->project, $period], 'workforce.payroll.payslip' => [$this->project, $period, $this->budi]] as $name => $parameters) {
            $this->actingAs($buyer)->get(route($name, $parameters))->assertForbidden();
            $this->actingAs($this->supervisor)->get(route($name, $parameters))->assertOk();
        }
    }

    public function test_a_period_or_worker_of_another_project_is_not_found(): void
    {
        [$other] = $this->team();
        $period = $this->period();
        $stranger = Worker::factory()->create();

        $this->actingAs($this->clerk)->get(route('workforce.payroll.show', [$other, $period]))->assertNotFound();
        $this->actingAs($this->clerk)->get(route('workforce.payroll.payslip', [$other, $period, $this->budi]))->assertNotFound();
        $this->actingAs($this->clerk)->get(route('workforce.payroll.payslip', [$this->project, $period, $stranger]))->assertNotFound();
    }

    public function test_the_worker_page_shows_payslips_and_the_balance_of_visible_projects(): void
    {
        [$other, $supervisor, $manager] = $this->team();
        $this->budi->crews()->create(['project_id' => $other->id, 'joined_on' => '2026-01-01']);
        $this->attendWeek($this->budi);
        $this->advance($this->budi, '600000');
        $this->advance($this->budi, '100000', project: $other, manager: $manager);
        $this->approved($this->period());

        // 270.000 of the 700.000 is repaid.
        Livewire::actingAs($this->clerk)->test(WorkerShow::class, ['worker' => $this->budi])->assertSee('Sisa kasbon Rp430.000')->assertSee('Rp630.000')->assertSee($this->project->name);
        Livewire::actingAs($supervisor)->test(WorkerShow::class, ['worker' => $this->budi])->assertSee('Sisa kasbon Rp430.000')->assertDontSee('Rp630.000');
    }

    public function test_holidays_are_kept_by_the_office(): void
    {
        $officer = $this->userWithRole(DefaultRole::WorkforceAdministrator);
        Livewire::actingAs($officer)->test(HolidayIndex::class)
            ->set('holiday_on', '2026-12-25')->set('name', 'Hari Natal')->call('save')->assertHasNoErrors()->assertSee('Jumat, 25 Desember 2026')
            ->set('holiday_on', '2026-12-25')->set('name', 'Natal lagi')->call('save')->assertHasErrors('holiday_on');

        $holiday = Holiday::query()->sole();
        Livewire::actingAs($this->supervisor)->test(HolidayIndex::class)->assertSee('Hari Natal')->assertDontSee('Tambah')->call('delete', $holiday->id)->assertForbidden();
        Livewire::actingAs($officer)->test(HolidayIndex::class)->call('delete', $holiday->id);
        $this->assertSame(0, Holiday::query()->count());
        $this->assertSame(['created', 'deleted'], AuditLog::query()->where('subject_type', 'holiday')->orderBy('id')->pluck('action')->all());
    }
}
