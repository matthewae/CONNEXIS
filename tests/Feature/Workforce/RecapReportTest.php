<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Core\Costing\ProjectCostReport;
use App\Core\Documents\Models\DocumentVersion;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Livewire\ReportIndex;
use App\Core\Reporting\Models\IssuedReport;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportVersion;
use App\Models\User;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\SettleCashAdvance;
use App\Modules\Workforce\AdjustmentKind;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\RecapLine;
use App\Modules\Workforce\Reports\AttendanceReport;
use App\Modules\Workforce\Reports\CashAdvanceReport;
use App\Modules\Workforce\Reports\OvertimeReport;
use App\Modules\Workforce\Reports\PayrollReport;
use App\Modules\Workforce\WorkerClass;
use App\Modules\Workforce\WorkRecap;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ReadsPdf;
use Tests\TestCase;

class RecapReportTest extends TestCase
{
    use PaysWages, ReadsPdf;

    private const WEEK = ['dari' => '2026-12-20', 'sampai' => '2026-12-26'];

    private const INTERNAL_ONLY = ['rekap-upah', 'rekap-kasbon'];

    private Worker $budi;

    private Worker $sari;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openProject();
        $this->project->update(['name' => 'Ruko Melati', 'location' => 'Bekasi']);
        $this->project->client->update(['name' => 'PT Contoh Graha']);
        $this->budi = $this->mason();
        $this->sari = Worker::factory()->internal()->onCrewOf($this->project)->earning('200000')
            ->create(['name' => 'Sari', 'position_id' => Position::query()->firstOrCreate(['name' => 'Kepala tukang'])->id]);
    }

    /**
     * @param  array<string, string>  $period
     */
    private function pdf(string $report, string $version, ?User $reader = null, array $period = self::WEEK): string
    {
        $response = $this->actingAs($reader ?? $this->finance)->get(route('projects.reports.pdf', [$this->project, $report, $version, ...$period]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');

        return $this->textOf((string) $response->getContent());
    }

    private function excel(string $report, ?User $reader = null): Worksheet
    {
        $response = $this->actingAs($reader ?? $this->finance)->get(route('projects.reports.sheet', [$this->project, $report, ...self::WEEK]))->assertOk();

        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    /**
     * @return list<array<int, mixed>>
     */
    private function rowsOf(Worksheet $sheet): array
    {
        return array_slice($sheet->toArray(null, true, false), 5);
    }

    private function filter(string $from = '2026-12-20', string $until = '2026-12-26'): ReportFilter
    {
        return new ReportFilter(CarbonImmutable::parse($from), CarbonImmutable::parse($until));
    }

    /**
     * @param  class-string<AttendanceReport|OvertimeReport>  $report
     */
    private function recap(string $report, ReportVersion $version = ReportVersion::Internal, ?ReportFilter $filter = null): WorkRecap
    {
        $filter ??= $this->filter();

        return ($version === ReportVersion::Internal
            ? app($report)->internal($this->finance, $this->project, $filter)
            : app($report)->external($this->project, $filter))->data['recap'];
    }

    public function test_both_versions_of_the_attendance_recap_show_the_same_days_but_only_one_shows_wages(): void
    {
        $this->attendWeek($this->budi);
        $this->attendWeek($this->sari);

        $internal = $this->pdf('rekap-kehadiran', 'internal');
        $external = $this->pdf('rekap-kehadiran', 'eksternal');

        foreach (['Rekap kehadiran', 'Ruko Melati', '20 Des sampai 26 Des 2026', 'Budi', 'Tukang batu', ' H H H H H H 6 '] as $shared) {
            $this->assertStringContainsString($shared, $internal);
            $this->assertStringContainsString($shared, $external);
        }

        $this->assertStringContainsString('Rp150.000 Rp900.000', $internal);
        $this->assertStringContainsString('Sari Kepala tukang Internal', $internal);
        $this->assertStringContainsString('Diperiksa oleh '.$this->project->client->name, $external);
        $this->assertLacksAmounts($external);
        $this->assertLacks(['Sari', 'Kepala tukang', 'tarif', 'upah', 'golongan', 'internal', $this->budi->code], $external);
    }

    public function test_a_client_never_learns_why_somebody_was_not_there(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $this->attend($this->budi, '2026-12-22', AttendanceStatus::HalfDay);
        $this->attend($this->budi, '2026-12-23', AttendanceStatus::Sick);
        $this->attend($this->budi, '2026-12-24', AttendanceStatus::Absent);
        $this->attend($this->mason('Cici'), '2026-12-21', AttendanceStatus::Sick);

        $internal = $this->pdf('rekap-kehadiran', 'internal');
        $external = $this->pdf('rekap-kehadiran', 'eksternal');

        $this->assertStringContainsString(' H ½ S A 1,5 ', $internal);
        $this->assertStringContainsString(' H ½ 1,5 ', $external);
        $this->assertStringContainsString('Cici', $internal);
        $this->assertLacks(['Cici', 'sakit', 'alpa', 'izin'], $external);
        $this->assertDoesNotMatchRegularExpression('/ [SAI] /', $external);
    }

    public function test_both_versions_of_the_overtime_recap_show_the_same_hours_but_only_one_shows_wages(): void
    {
        $this->attend($this->budi, '2026-12-22');
        $this->attend($this->sari, '2026-12-22');
        $this->overtime($this->budi, '2026-12-22', 90);
        $this->overtime($this->sari, '2026-12-22', 60);

        $internal = $this->pdf('rekap-lembur', 'internal');
        $external = $this->pdf('rekap-lembur', 'eksternal');

        foreach (['Rekap lembur', 'Budi', 'Sel, 22 Des 2026', '16.00', '17.30', '1 jam 30 menit'] as $shared) {
            $this->assertStringContainsString($shared, $internal);
            $this->assertStringContainsString($shared, $external);
        }

        $this->assertStringContainsString('Cor kolom', $internal);
        $this->assertStringContainsString('SPKL-', $internal);
        $this->assertStringContainsString('Rp54.190', $internal);
        $this->assertLacksAmounts($external);
        $this->assertLacks(['Sari', 'Cor kolom', 'SPKL', 'upah', 'tarif', 'golongan', 'internal'], $external);
    }

    public function test_overtime_that_did_not_happen_is_in_neither_version(): void
    {
        $this->attend($this->budi, '2026-12-22');
        $this->attend($this->budi, '2026-12-23');
        $this->overtime($this->budi, '2026-12-22', 60);
        $this->overtime($this->budi, '2026-12-23', 120);
        OvertimeAssignment::query()->where('work_date', Carbon::parse('2026-12-23'))->sole()->update(['status' => OvertimeStatus::Approved]);

        foreach (ReportVersion::cases() as $version) {
            $this->assertSame(60, $this->recap(OvertimeReport::class, $version)->total()->minutes());
        }
    }

    public function test_the_external_versions_never_even_ask_the_database_for_wages(): void
    {
        $this->attendWeek($this->budi);
        $this->overtime($this->budi, '2026-12-22', 60);
        $this->advance($this->budi, '100000');
        $queries = '';
        DB::listen(function ($query) use (&$queries): void {
            $queries .= $query->sql."\n";
        });

        $this->pdf('rekap-kehadiran', 'eksternal');
        $this->pdf('rekap-lembur', 'eksternal');

        $this->assertStringContainsString('attendances', $queries);
        $this->assertStringContainsString('overtime_candidates', $queries);
        $this->assertLacks([
            'worker_rates', 'payslips', 'payslip_lines', 'payroll_periods', 'payroll_adjustments', 'cash_advance', 'cost_entries', 'worker_files', 'holidays',
            '"attendances".*', '"workers".*', '`attendances`.*', '`workers`.*', '"attendances"."status"', '`attendances`.`status`', 'attendances.notes', 'purpose', 'national_id',
        ], $queries);
    }

    #[DataProvider('weeks')]
    public function test_the_wages_in_the_recap_are_those_on_the_payslip(string $dailyRate, bool $hasHoliday, bool $hasRaise): void
    {
        $worker = $this->mason('Dodi', $dailyRate);

        if ($hasHoliday) {
            $this->christmas();
        }

        if ($hasRaise) {
            $worker->rates()->create(['daily_rate' => '163333', 'effective_from' => '2026-12-24', 'created_by' => $this->clerk->id]);
        }

        $this->attendWeek($worker);
        $this->attend($this->budi, '2026-12-22', AttendanceStatus::HalfDay);
        $this->attend($this->budi, '2026-12-23', AttendanceStatus::Leave);

        foreach (['2026-12-21' => 95, '2026-12-22' => 50, '2026-12-25' => 135] as $date => $minutes) {
            $this->overtime($worker, $date, $minutes);
        }

        $period = $this->period();
        $attendance = $this->recap(AttendanceReport::class)->workers()->keyBy('workerId');
        $overtime = $this->recap(OvertimeReport::class)->workers()->keyBy('workerId');

        foreach ([$worker, $this->budi] as $person) {
            $payslip = $this->slip($period, $person);
            $this->assertEquals((float) $payslip->attendance_earnings, (float) (string) $attendance[$person->id]->wage?->amount);
            $this->assertEquals((float) $payslip->overtime_earnings, (float) (string) ($overtime->get($person->id)?->wage?->amount ?? 0));
        }

        $this->assertGreaterThan(0, (float) $this->slip($period, $worker)->overtime_earnings);
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function weeks(): array
    {
        return [
            'a normal week' => ['150000', false, false],
            'an uneven rate' => ['137777', false, false],
            'a holiday' => ['137777', true, false],
            'a raise in the middle of the week' => ['150000', false, true],
            'a raise and a holiday' => ['137777', true, true],
        ];
    }

    public function test_a_missing_rate_is_said_instead_of_counted_as_nothing(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $this->attend(Worker::factory()->onCrewOf($this->project)->create(['name' => 'Tanpa Tarif']), '2026-12-21');

        $text = $this->pdf('rekap-kehadiran', 'internal');

        $this->assertStringContainsString('Tarif belum diisi', $text);
        $this->assertStringContainsString('Belum lengkap', $text);
        $this->assertStringContainsString('Rp150.000', $text);
        $this->assertNull($this->recap(AttendanceReport::class)->total()->wage?->amount);
    }

    public function test_a_month_is_split_into_wage_weeks_and_added_up(): void
    {
        $this->attendWeek($this->budi, '2026-12-14');
        $this->attendWeek($this->budi);
        $this->attend($this->budi, '2026-12-01');

        $recap = $this->recap(AttendanceReport::class, ReportVersion::External, $this->filter('2026-12-02', '2026-12-24'));

        $this->assertSame([['2026-12-13', '2026-12-19', 6.0], ['2026-12-20', '2026-12-24', 4.0]], $recap->weeks
            ->map(fn ($week): array => [$week->from->toDateString(), $week->until->toDateString(), $week->lines->sum(fn (RecapLine $line): float => $line->days())])->all());
        $this->assertSame([1, 10.0, 1], [$recap->workers()->count(), $recap->total()->days(), $recap->total()->people()]);
        $this->assertStringContainsString('Jumlah per pekerja', $this->pdf('rekap-kehadiran', 'eksternal', period: ['dari' => '2026-12-02', 'sampai' => '2026-12-24']));
    }

    public function test_a_change_of_position_gives_two_lines_that_count_as_one_person(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $this->budi->update(['position_id' => Position::query()->firstOrCreate(['name' => 'Mandor'])->id]);
        $this->attend($this->budi->refresh(), '2026-12-22');

        $recap = $this->recap(AttendanceReport::class, ReportVersion::External);

        $this->assertSame(['Tukang batu', 'Mandor'], $recap->lines()->map(fn (RecapLine $line): string => $line->positionName)->all());
        $this->assertSame([1, 2.0], [$recap->total()->people(), $recap->total()->days()]);
    }

    public function test_another_project_is_never_part_of_a_recap(): void
    {
        [$other] = $this->team();
        $this->attend($this->budi, '2026-12-21', project: $other);

        $this->assertSame(0, app(AttendanceReport::class)->countRows(ReportVersion::Internal, $this->project, $this->filter()));
        $this->actingAs($this->finance)->get(route('projects.reports.pdf', [$other, 'rekap-kehadiran', 'internal', ...self::WEEK]))->assertNotFound();
    }

    public function test_excel_has_a_row_for_every_day_with_real_numbers(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $this->attend($this->budi, '2026-12-22', AttendanceStatus::Sick);
        $this->overtime($this->budi, '2026-12-21', 90);

        $attendance = $this->excel('rekap-kehadiran');
        $this->assertSame(['Tanggal', 'Nama pekerja', 'Kode', 'Golongan', 'Jabatan', 'Kehadiran', 'Masuk', 'Pulang', 'Hari kerja', 'Tarif harian', 'Upah'], $attendance->rangeToArray('A5:K5')[0]);
        $this->assertSame('21/12/2026', $attendance->getCell('A6')->getFormattedValue());
        $this->assertEquals(['Budi', $this->budi->code, 'Eksternal', 'Tukang batu', 'Hadir'], $attendance->rangeToArray('B6:F6')[0]);
        $this->assertEquals([1, 150000, 150000], $attendance->rangeToArray('I6:K6', formatData: false)[0]);
        $this->assertEquals([0, 150000, 0], $attendance->rangeToArray('I7:K7', formatData: false)[0]);

        $row = $this->rowsOf($this->excel('rekap-lembur'))[0];
        $this->assertContains('Cor kolom', $row);
        $this->assertContains(1.5, $row);
    }

    public function test_a_period_with_too_many_workers_fits_in_excel_but_not_in_a_pdf(): void
    {
        $this->attend($this->budi, '2026-12-21');
        $record = (array) DB::table('attendances')->first();
        unset($record['id']);
        $workers = Worker::factory()->count(6)->create();

        // Six workers with 1.000 days each, spread over far more weeks than one PDF can hold.
        foreach ($workers as $worker) {
            foreach (array_chunk(range(1, 1000), 50) as $days) {
                DB::table('attendances')->insert(array_map(fn (int $day): array => [...$record, 'worker_id' => $worker->id, 'work_date' => Carbon::parse('2026-12-20')->subDays($day)], $days));
            }
        }

        $period = ['dari' => '2024-03-01', 'sampai' => '2026-12-26'];
        $this->actingAs($this->finance)->get(route('projects.reports.index', [$this->project, 'laporan' => 'rekap-kehadiran', ...$period]))
            ->assertOk()->assertSee('Terlalu banyak baris untuk satu PDF. Perpendek periodenya.')->assertSee('Unduh Excel')->assertDontSee('Buka PDF')->assertDontSee('Terbitkan PDF');
    }

    public function test_an_approved_week_appears_in_the_wage_recap_with_its_payment(): void
    {
        $this->attendWeek($this->budi);
        $this->attendWeek($this->sari);
        $this->advance($this->budi, '600000');
        $period = $this->period();
        app(ChangePayroll::class)->adjust($this->clerk, $period, $this->sari->id, AdjustmentKind::Addition, '50000', 'Uang makan');

        $this->actingAs($this->finance)->get(route('projects.reports.index', [$this->project, 'laporan' => 'rekap-upah', ...self::WEEK]))->assertSee('Tidak ada catatan pada periode ini.');

        $this->approved($period);
        $payslip = Payslip::query()->whereBelongsTo($this->budi)->sole();
        $payslip->update(['paid_on' => '2026-12-26', 'paid_by' => $this->finance->id]);

        $text = $this->pdf('rekap-upah', 'internal');
        $this->assertStringContainsString("{$period->refresh()->number} 2 Rp2.150.000 - Rp270.000 Rp1.880.000 Rp1.250.000", $text);
        $this->assertStringContainsString('Budi Tukang batu Rp900.000 - - - Rp270.000 Rp630.000 26 Des 2026', $text);
        $this->assertStringContainsString('Sari Kepala tukang Rp1.200.000 - Rp50.000 - - Rp1.250.000 Belum', $text);

        $rows = $this->rowsOf($this->excel('rekap-upah'));
        $this->assertCount(2, $rows);
        $this->assertEquals([$period->number, 'Budi', $this->budi->code, 'Eksternal', 'Tukang batu', 900000, 0, 0, 0, 270000, 630000], array_slice($rows[0], 2, 11));
        $this->assertSame([$this->finance->name, null], [$rows[0][14], $rows[1][14]]);
    }

    public function test_a_week_belongs_to_the_month_of_its_last_day(): void
    {
        $this->attendWeek($this->budi);
        $this->approved($this->period());

        foreach ([['2026-12-01', '2026-12-25', 0], ['2026-12-26', '2026-12-31', 1]] as [$from, $until, $count]) {
            $this->assertSame($count, app(PayrollReport::class)->countRows(ReportVersion::Internal, $this->project, $this->filter($from, $until)));
        }
    }

    public function test_the_cash_advance_recap_goes_from_the_old_balance_to_the_new_one(): void
    {
        $this->attendWeek($this->budi);
        $advance = $this->advance($this->budi, '600000', '2026-12-16');
        $settle = app(SettleCashAdvance::class);
        $settle->repay($this->clerk, $advance, '100000', Carbon::parse('2026-12-18'), 'Dikembalikan ke kantor');
        $wrong = $settle->repay($this->clerk, $advance, '75000', Carbon::parse('2026-12-21'), 'Salah catat');
        $settle->cancelRepayment($this->clerk, $advance, $wrong->id, 'Salah orang');
        $settle->repay($this->clerk, $advance, '50000', Carbon::parse('2026-12-22'), 'Titip lewat mandor');
        $this->advance($this->sari, '200000');
        $this->requested($this->sari, '90000', '2026-12-26');
        $this->approved($this->period());

        $data = app(CashAdvanceReport::class)->internal($this->finance, $this->project, $this->filter())->data;
        $this->assertEquals([['Budi', 500000, 0, 270000, 50000, 180000], ['Sari', 0, 200000, 0, 0, 200000]], $data['balances']
            ->map(fn (object $row): array => [$row->worker_name, (float) $row->owed_before, (float) $row->given, (float) $row->deducted, (float) $row->returned, (float) $row->owed_after])->all());
        $this->assertSame([['Budi', 'returned'], ['Sari', 'paid'], ['Budi', 'deducted']], $data['movements']->map(fn (object $row): array => [$row->worker_name, $row->kind])->all());

        $text = $this->pdf('rekap-kasbon', 'internal');
        $this->assertStringContainsString('Titip lewat mandor', $text);
        $this->assertLacks(['Salah catat'], $text);

        $rows = $this->rowsOf($this->excel('rekap-kasbon'));
        $this->assertSame('Sisa sebelum periode ini', $rows[0][4]);
        $this->assertEquals(380000, array_sum(array_column($rows, 6)) - array_sum(array_column($rows, 7)));
    }

    public function test_a_settled_cash_advance_from_before_the_period_is_left_out(): void
    {
        $advance = $this->advance($this->budi, '100000', '2026-12-09');
        app(SettleCashAdvance::class)->repay($this->clerk, $advance, '100000', Carbon::parse('2026-12-16'), 'Lunas tunai');

        $this->assertSame(0, app(CashAdvanceReport::class)->countRows(ReportVersion::Internal, $this->project, $this->filter()));
        $this->assertSame(3, app(CashAdvanceReport::class)->countRows(ReportVersion::Internal, $this->project, $this->filter('2026-12-01')));
    }

    public function test_the_number_of_another_project_stays_out_of_the_cash_advance_recap(): void
    {
        [$other, , $otherManager, $otherFinance] = $this->team();
        $this->budi->crews()->create(['project_id' => $other->id, 'joined_on' => '2026-01-01']);
        $this->advance($this->budi, '200000');
        $this->attendWeek($this->budi, project: $other);
        $period = $this->period(project: $other);
        app(ChangePayroll::class)->submit($this->clerk, $period, $this->sheet($period)->fingerprint());
        $this->approve($period, $otherManager, $otherFinance);

        $text = $this->pdf('rekap-kasbon', 'internal');

        $this->assertStringContainsString('Dipotong dari upah di proyek lain', $text);
        $this->assertLacks([$period->refresh()->number], $text);
    }

    public function test_wages_and_cash_advances_have_no_version_for_clients(): void
    {
        $this->attendWeek($this->budi);
        $this->approved($this->period());
        $this->advance($this->budi, '100000');

        foreach (self::INTERNAL_ONLY as $report) {
            foreach ([$this->finance, $this->manager, $this->userWithRole(DefaultRole::SuperAdministrator)] as $reader) {
                $this->actingAs($reader)->get(route('projects.reports.pdf', [$this->project, $report, 'internal', ...self::WEEK]))->assertOk();
                $this->get(route('projects.reports.pdf', [$this->project, $report, 'eksternal', ...self::WEEK]))->assertNotFound();
            }

            Livewire::actingAs($this->finance)->withQueryParams(['laporan' => $report, ...self::WEEK])->test(ReportIndex::class, ['project' => $this->project])
                ->assertSee('hanya untuk internal dan tidak punya versi untuk klien')->assertDontSee('Terbitkan PDF')->assertDontSee('Versi eksternal')
                ->call('issue')->assertForbidden();
        }

        $this->assertSame(0, IssuedReport::query()->count());
    }

    public function test_each_role_gets_the_reports_that_fit_its_work(): void
    {
        $this->attendWeek($this->budi);
        $url = fn (string $report, string $version): string => route('projects.reports.pdf', [$this->project, $report, $version, ...self::WEEK]);

        foreach ([[$this->clerk, 200, 404], [$this->manager, 200, 200], [$this->finance, 200, 200], [$this->supervisor, 404, 404], [$this->memberOf($this->project, DefaultRole::WarehouseOfficer), 404, 404]] as [$reader, $internal, $external]) {
            $this->actingAs($reader)->get($url('rekap-kehadiran', 'internal'))->assertStatus($internal);
            $this->get($url('rekap-kehadiran', 'eksternal'))->assertStatus($external);
        }

        $this->actingAs($this->memberOf(Project::factory()->withModules()->create(), DefaultRole::FinanceOfficer))->get($url('rekap-kehadiran', 'internal'))->assertNotFound();
    }

    public function test_whoever_may_print_attendance_but_not_see_wages_gets_no_amounts(): void
    {
        $this->attendWeek($this->budi);
        $this->overtime($this->budi, '2026-12-22', 60);
        $reader = User::factory()->create();
        $role = Role::query()->create(['name' => 'pencatat', 'label' => 'Pencatat', 'guard_name' => 'web']);
        $role->givePermissionTo('projects.view', 'workforce.attendance.view', 'workforce.attendance.export', 'workforce.overtime.view', 'workforce.overtime.export');
        $this->project->members()->create(['user_id' => $reader->id, 'role_id' => $role->id]);

        foreach (['rekap-kehadiran', 'rekap-lembur'] as $report) {
            $text = $this->pdf($report, 'internal', $reader);
            $this->assertStringContainsString('Budi', $text);
            $this->assertLacksAmounts($text);
            $this->assertLacks(['tarif', 'Upah'], $text);
            $this->assertLacks(['Tarif', 'Upah'], implode(' ', array_filter($this->excel($report, $reader)->rangeToArray('A5:N5')[0])));
        }

        foreach (self::INTERNAL_ONLY as $report) {
            $this->get(route('projects.reports.pdf', [$this->project, $report, 'internal', ...self::WEEK]))->assertNotFound();
        }
    }

    public function test_an_issued_attendance_recap_is_kept_with_its_number(): void
    {
        Storage::fake('local');
        $this->attendWeek($this->budi);

        Livewire::actingAs($this->finance)->withQueryParams(['laporan' => 'rekap-kehadiran', ...self::WEEK])->test(ReportIndex::class, ['project' => $this->project])
            ->assertSee('Versi internal')->assertSee('Versi eksternal')->assertSee('tanpa tarif dan upah')
            ->call('issue')->assertRedirect();

        $issued = IssuedReport::query()->sole();
        $this->assertStringContainsString('/LAP/', $issued->number);
        $this->attend($this->budi, '2026-12-20');
        $this->assertStringContainsString(' H H H H H H 6 ', $this->textOf((string) Storage::disk('local')->get(DocumentVersion::query()->whereBelongsTo($issued->document)->sole()->path)));
    }

    public function test_a_report_can_cover_one_worker_and_has_no_material_categories(): void
    {
        $this->attendWeek($this->budi);
        $this->attendWeek($this->mason('Cici'));

        $text = $this->pdf('rekap-kehadiran', 'eksternal', period: [...self::WEEK, 'cari' => 'cici', 'kategori' => '1']);

        $this->assertStringContainsString('pencarian "cici"', $text);
        $this->assertLacks(['Budi', 'kategori'], $text);
    }

    public function test_the_pages_of_the_module_lead_to_their_reports(): void
    {
        $week = route('projects.reports.index', [$this->project, 'laporan' => 'rekap-kehadiran', ...self::WEEK]);

        $this->actingAs($this->clerk)->get(route('workforce.attendance.index', $this->project))->assertOk()->assertSee($week);

        foreach (['workforce.overtime.index' => 'rekap-lembur', 'workforce.payroll.index' => 'rekap-upah', 'workforce.cash-advances.index' => 'rekap-kasbon'] as $page => $report) {
            $this->get(route($page, $this->project))->assertOk()->assertSee(route('projects.reports.index', [$this->project, 'laporan' => $report]));
        }

        $this->actingAs($this->supervisor);

        foreach (['workforce.attendance.index', 'workforce.overtime.index'] as $page) {
            $this->get(route($page, $this->project))->assertOk()->assertDontSee('Cetak atau Excel');
        }
    }

    public function test_the_recap_of_all_costs_waits_for_wages_that_nobody_approved(): void
    {
        $this->attendWeek($this->budi);
        $gap = fn (string $from = '2026-12-01', string $until = '2026-12-26'): ?string => app(ProjectCostReport::class)
            ->gap($this->project, new ReportFilter(CarbonImmutable::parse($from), CarbonImmutable::parse($until)));

        $this->assertSame('Upah 20 sampai 26 Desember 2026 belum disetujui. Selesaikan dulu di Upah mingguan, atau pilih periode tanpa minggu itu.', $gap());
        $this->assertStringContainsString('Upah 20 sampai 26 Desember 2026 belum disetujui', $this->pdf('rekap-biaya', 'internal', $this->withOtherCost()));

        // Wages count on the last day of the week, so a period that ends before misses nothing.
        $this->assertNull($gap(until: '2026-12-25'));

        $this->attend($this->budi, '2026-12-08');
        $this->assertStringStartsWith('Upah 2 minggu belum disetujui, yang paling awal 6 sampai 12 Desember 2026.', (string) $gap());

        $this->approved($this->period('2026-12-08'));
        $this->approved($this->period());
        $this->assertNull($gap());

        // Found out later, this day is paid and dated with the next week.
        $this->attend($this->sari, '2026-12-22');
        $this->assertNull($gap());
        $text = $this->pdf('rekap-biaya', 'internal');
        $this->assertStringContainsString('6 hari kerja', $text);
        $this->assertLacks(['Budi', 'belum disetujui'], $text);
    }

    /**
     * Decided by the company: the client pays for everyone who worked, although the attendance recap for the
     * client lists external workers only.
     */
    public function test_the_client_pays_for_internal_and_external_workers_without_seeing_who_they_are(): void
    {
        PricingRule::query()->create(['module' => 'workforce', 'method' => PricingMethod::Percentage, 'value' => '10', 'effective_from' => '2026-01-01']);
        $this->assertSame([WorkerClass::External, WorkerClass::Internal], [$this->budi->class, $this->sari->class]);
        $this->attendWeek($this->budi);
        $this->attendWeek($this->sari);
        $this->approved($this->period());

        $costs = $this->pdf('rekap-biaya', 'eksternal');
        $this->assertStringContainsString('Kepala tukang', $costs);
        $this->assertStringContainsString('Rp1.320.000', $costs);
        $this->assertStringContainsString('Rp990.000', $costs);
        $this->assertStringContainsString('Rp2.310.000', $costs);
        $this->assertLacks(['Budi', 'Sari'], $costs);

        $attendance = $this->pdf('rekap-kehadiran', 'eksternal');
        $this->assertStringContainsString('Budi', $attendance);
        $this->assertLacks(['Sari'], $attendance);
    }

    public function test_overtime_without_approved_wages_is_missing_too(): void
    {
        $this->overtime($this->budi, '2026-12-22', 120);

        $this->assertStringStartsWith('Upah 20 sampai 26 Desember 2026 belum disetujui.', (string) app(ProjectCostReport::class)
            ->gap($this->project, new ReportFilter(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'))));
    }

    /**
     * A report without a single cost has nothing to print, so there is one that has nothing to do with wages.
     */
    private function withOtherCost(): User
    {
        app(CostRecorder::class)->record($this->finance, $this->project, 'material', $this->project, CarbonImmutable::parse('2026-12-21'), [new CostLine('Paku', '1', '20000')]);

        return $this->finance;
    }
}
