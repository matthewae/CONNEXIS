<?php

namespace Database\Seeders;

use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Actions\ChangeCrew;
use App\Modules\Workforce\Actions\ChangeOvertime;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\OpenPayroll;
use App\Modules\Workforce\Actions\PayPayslips;
use App\Modules\Workforce\Actions\PlanOvertime;
use App\Modules\Workforce\Actions\RecordAttendance;
use App\Modules\Workforce\Actions\RecordOvertimeHours;
use App\Modules\Workforce\Actions\RequestCashAdvance;
use App\Modules\Workforce\Actions\RequestCorrection;
use App\Modules\Workforce\Actions\SaveWorker;
use App\Modules\Workforce\Actions\SettleCashAdvance;
use App\Modules\Workforce\Actions\SetWorkerRate;
use App\Modules\Workforce\Actions\WorkerFiles;
use App\Modules\Workforce\AdjustmentKind;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\CashAdvanceData;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\Holiday;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimePlan;
use App\Modules\Workforce\PayrollCalculator;
use App\Modules\Workforce\WorkDate;
use App\Modules\Workforce\WorkerClass;
use App\Modules\Workforce\WorkerFileKind;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sample workers with two weeks of attendance, some overtime, cash advances, and the wages of one week.
 * Everyone is made up, and the identity numbers start with 99, which is not a province.
 */
class WorkforceDemoSeeder extends Seeder
{
    /** Name, class, position, and daily rate. */
    private const CREW = [
        ['Slamet Riyadi', WorkerClass::Internal, 'Mandor', '230000'],
        ['Agus Salim', WorkerClass::Internal, 'Kepala tukang', '200000'],
        ['Dedi Kurniawan', WorkerClass::Internal, 'Tukang besi', '180000'],
        ['Eko Prasetyo', WorkerClass::Internal, 'Tukang listrik', '185000'],
        ['Fajar Hidayat', WorkerClass::Internal, 'Pembantu tukang', '140000'],
        ['Bambang Sutrisno', WorkerClass::External, 'Tukang batu', '170000'],
        ['Cecep Supriatna', WorkerClass::External, 'Tukang batu', '170000'],
        ['Gunawan Wibisono', WorkerClass::External, 'Tukang kayu', '175000'],
        ['Herman Susilo', WorkerClass::External, 'Tukang kayu', '175000'],
        ['Imam Fauzi', WorkerClass::External, 'Tukang besi', '175000'],
        ['Joko Purnomo', WorkerClass::External, 'Pembantu tukang', '135000'],
        ['Karyadi', WorkerClass::External, 'Pembantu tukang', '135000'],
        ['Lukman Hakim', WorkerClass::External, 'Pembantu tukang', '135000'],
        ['Mulyono', WorkerClass::External, 'Pembantu tukang', null],
    ];

    /** Exceptions as working days ago, place in the crew, status, and note. Everyone else was present. */
    private const EXCEPTIONS = [
        [2, 6, AttendanceStatus::Sick, 'Demam, ada surat dokter'],
        [3, 6, AttendanceStatus::Sick, 'Demam'],
        [3, 11, AttendanceStatus::HalfDay, 'Pulang setelah makan siang'],
        [4, 3, AttendanceStatus::Leave, 'Acara keluarga'],
        [5, 12, AttendanceStatus::Absent, null],
        [7, 9, AttendanceStatus::HalfDay, null],
        [8, 12, AttendanceStatus::Absent, null],
        [9, 1, AttendanceStatus::Leave, 'Mengurus surat'],
    ];

    private Project $project;

    private User $administrator;

    private User $supervisor;

    private User $manager;

    private User $finance;

    public function run(): void
    {
        $this->project = Project::query()->where('code', 'RUKO-TS')->firstOrFail();
        $this->administrator = $this->user('hrd');
        $this->supervisor = $this->user('pengawas');
        $this->manager = $this->user('manajer');
        $this->finance = $this->user('keuangan');

        if (Worker::query()->exists()) {
            $this->addToEarlierSamples();

            return;
        }

        $this->holidays();

        $crew = $this->workers();

        $days = array_values(array_filter(
            array_map(fn (int $daysAgo): Carbon => today()->subDays($daysAgo), range(1, 12)),
            fn (Carbon $day): bool => ! $day->isSunday() && Holiday::query()->where('holiday_on', $day)->doesntExist(),
        ));

        try {
            foreach (array_reverse($days, preserve_keys: true) as $index => $day) {
                $this->attendance($crew, $day, $index + 1);
            }
            $this->overtime($crew, array_slice($days, 0, 4));
        } finally {
            Carbon::setTestNow();
        }

        $this->corrections($crew);
        $this->wages($crew);
    }

    /**
     * @return list<Worker>
     */
    private function workers(): array
    {
        $workers = [];
        $startsOn = today()->subWeeks(5);

        foreach (self::CREW as $index => [$name, $class, $position, $rate]) {
            $workers[] = app(SaveWorker::class)->register($this->administrator, [
                'name' => $name,
                'class' => $class->value,
                'position_id' => Position::query()->where('name', $position)->firstOrFail()->id,
                'phone' => sprintf('0800 0000 %04d', $index + 1),
                'notes' => null,
            ], $this->project, $startsOn, sprintf('990101%02d0190%04d', $index + 1, $index + 1), 'Jalan Contoh No. '.($index + 1), $rate);
        }

        app(SetWorkerRate::class)->handle($this->administrator, $workers[0], '245000', today()->addWeek());
        app(WorkerFiles::class)->add($this->administrator, $workers[0], WorkerFileKind::IdentityCard, $this->picture(), 'Contoh, bukan KTP sungguhan');
        app(ChangeCrew::class)->add($this->administrator, Project::query()->where('code', 'SDN-04')->firstOrFail(), [$workers[3]->id], $startsOn);

        return $workers;
    }

    /**
     * @param  list<Worker>  $crew
     */
    private function attendance(array $crew, Carbon $day, int $workDaysAgo): void
    {
        $changes = [];

        foreach ($crew as $index => $worker) {
            $exception = array_values(array_filter(self::EXCEPTIONS, fn (array $row): bool => $row[0] === $workDaysAgo && $row[1] === $index))[0] ?? null;
            $changes[] = new AttendanceChange($worker->id, null, $this->entry($worker, $exception[2] ?? AttendanceStatus::Present, $exception[3] ?? null));
        }

        // Attendance is filled in at the end of its own day, and the history should say so.
        Carbon::setTestNow($day->copy()->setTime(17, 10));
        app(RecordAttendance::class)->handle($this->supervisor, $this->project, $day, $changes);
    }

    private function entry(Worker $worker, AttendanceStatus $status, ?string $note = null): AttendanceEntry
    {
        $isInternal = $worker->class === WorkerClass::Internal;

        return match ($status) {
            AttendanceStatus::Present => new AttendanceEntry($status, $isInternal ? '07:00' : '08:00', $isInternal ? '17:00' : '16:00', $note),
            AttendanceStatus::HalfDay => new AttendanceEntry($status, $isInternal ? '07:00' : '08:00', '12:00', $note),
            default => new AttendanceEntry($status, note: $note),
        };
    }

    /**
     * One correction that was approved, and one that waits for the project manager.
     *
     * @param  list<Worker>  $crew
     */
    private function corrections(array $crew): void
    {
        $approved = $this->correction($crew[9], 'Imam bekerja sampai sore, ada di foto lapangan');
        app(DecideApproval::class)->approve($this->manager, ApprovalRequest::query()->whereMorphedTo('approvable', $approved)->firstOrFail()->id, 1);
        $this->correction($crew[12], 'Lukman hadir, tetapi lupa dicatat');
    }

    /**
     * Ask to change the oldest day on which this worker was not present the whole day.
     */
    private function correction(Worker $worker, string $reason): AttendanceCorrection
    {
        $record = Attendance::query()->whereBelongsTo($worker)->whereNot('status', AttendanceStatus::Present)->orderBy('work_date')->firstOrFail();

        return app(RequestCorrection::class)->handle($this->supervisor, $this->project, $record->work_date, [
            new AttendanceChange($worker->id, $record->entry(), $this->entry($worker, AttendanceStatus::Present)),
        ], $reason);
    }

    /**
     * Samples that were made before overtime or wages existed get them too, unless people have changed
     * them in the meantime.
     */
    private function addToEarlierSamples(): void
    {
        $workers = Worker::query()->whereIn('name', array_column(self::CREW, 0))->get()->keyBy('name');

        if ($workers->count() !== count(self::CREW)) {
            return;
        }

        $crew = array_map(fn (array $row): Worker => $workers[$row[0]], self::CREW);
        $days = AttendanceSheet::query()->whereBelongsTo($this->project)->orderByDesc('work_date')->limit(4)->get()->map(fn (AttendanceSheet $sheet): Carbon => $sheet->work_date)->values()->all();

        if (OvertimeAssignment::query()->doesntExist() && count($days) === 4) {
            $this->attempt('lembur', function () use ($crew, $days): void {
                $this->overtime($crew, $days);
            });
        }

        if (CashAdvance::query()->doesntExist() && PayrollPeriod::query()->doesntExist()) {
            $this->attempt('kasbon dan upah', function () use ($crew): void {
                $this->holidays();
                $this->wages($crew);
            });
        }
    }

    /**
     * @param  Closure(): void  $add
     */
    private function attempt(string $sample, Closure $add): void
    {
        try {
            DB::transaction($add);
        } catch (BusinessRuleViolation $e) {
            $this->command->warn("Contoh {$sample} dilewati: {$e->getMessage()}");
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Holidays that have the same date every year. The others follow from a decree of the government.
     */
    private function holidays(): void
    {
        foreach ([today()->year, today()->year + 1] as $year) {
            foreach (['01-01' => 'Tahun Baru Masehi', '05-01' => 'Hari Buruh Internasional', '06-01' => 'Hari Lahir Pancasila', '08-17' => 'Hari Kemerdekaan', '12-25' => 'Hari Natal'] as $date => $name) {
                Holiday::query()->firstOrCreate(['holiday_on' => Carbon::parse("{$year}-{$date}")], ['name' => $name, 'created_by' => $this->administrator->id]);
            }
        }
    }

    /**
     * The first complete week is approved and paid, except for two people who still have to collect their
     * money. Later weeks are left for whoever tries the application.
     *
     * @param  list<Worker>  $crew
     */
    private function wages(array $crew): void
    {
        $firstDay = AttendanceSheet::query()->whereBelongsTo($this->project)->orderBy('work_date')->firstOrFail()->work_date;
        $saturday = WorkDate::next($firstDay, Carbon::SATURDAY);
        $wednesday = $saturday->copy()->subDays(3)->max($firstDay);

        // Nobody can be paid before everyone has a rate.
        if ($crew[13]->rates()->doesntExist()) {
            app(SetWorkerRate::class)->handle($this->administrator, $crew[13], '135000', $firstDay);
        }

        Carbon::setTestNow($wednesday->copy()->setTime(10, 0));
        $this->paidAdvance($crew[6], '600000', 'Biaya sekolah anak');
        $this->paidAdvance($crew[5], '250000', 'Memperbaiki sepeda motor');

        Carbon::setTestNow($saturday->copy()->setTime(18, 30));
        $period = app(OpenPayroll::class)->handle($this->administrator, $this->project, $saturday);
        app(ChangePayroll::class)->adjust($this->administrator, $period, $crew[0]->id, AdjustmentKind::Addition, '75000', 'Uang makan lembur mandor');
        app(ChangePayroll::class)->submit($this->administrator, $period, app(PayrollCalculator::class)->calculate($period)->fingerprint());
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $period)->firstOrFail();
        app(DecideApproval::class)->approve($this->manager, $request->id, 1);
        app(DecideApproval::class)->approve($this->finance, $request->id, 2);
        $absent = [$crew[11]->id, $crew[12]->id];
        app(PayPayslips::class)->handle($this->finance, $period, array_values($period->payslips()->whereNotIn('worker_id', $absent)->pluck('id')->all()), today());
        Carbon::setTestNow();

        $this->requestAdvance($crew[7], '400000', 'Berobat orang tua', isApproved: true);
        $this->requestAdvance($crew[8], '1500000', 'Uang muka kontrakan', isApproved: false);
    }

    private function paidAdvance(Worker $worker, string $amount, string $purpose): void
    {
        $advance = $this->requestAdvance($worker, $amount, $purpose, isApproved: true);
        app(SettleCashAdvance::class)->pay($this->finance, $this->project, [$advance->id], today());
    }

    private function requestAdvance(Worker $worker, string $amount, string $purpose, bool $isApproved): CashAdvance
    {
        $advance = app(RequestCashAdvance::class)->handle($this->administrator, $this->project, new CashAdvanceData($worker->id, $amount, $purpose, today()));

        if ($isApproved) {
            app(DecideApproval::class)->approve($this->manager, ApprovalRequest::query()->whereMorphedTo('approvable', $advance)->firstOrFail()->id, 1);
        }

        return $advance;
    }

    /**
     * Three finished overtimes that give some people more turns than others, and one that waits for its hours.
     *
     * @param  list<Worker>  $crew
     * @param  list<Carbon>  $days  latest first
     */
    private function overtime(array $crew, array $days): void
    {
        $this->pickedOvertime($days[3], 'Pengecoran kolom lantai 2', [$crew[0], $crew[5], $crew[7]], '18:00', [2 => '17:15']);
        $this->pickedOvertime($days[2], 'Pasang bekisting balok', [$crew[7], $crew[8]], '17:30', []);
        $this->drawnOvertime($days[1], 'Pengecoran balok lantai 2', 4, records: true);
        $this->drawnOvertime($days[0], 'Menurunkan besi dan semen', 3, records: false);
    }

    /**
     * @param  list<Worker>  $workers
     * @param  array<int, string>  $earlier  who stopped before the planned end, by place in the list
     */
    private function pickedOvertime(Carbon $day, string $purpose, array $workers, string $until, array $earlier): void
    {
        Carbon::setTestNow($day->copy()->setTime(17, 20));
        $overtime = app(PlanOvertime::class)->pick($this->supervisor, $this->project, $day, new OvertimePlan($purpose, $until), array_map(fn (Worker $worker): int => $worker->id, $workers));
        $this->approve($overtime);
        $this->recordHours($overtime, $earlier);
    }

    /**
     * A draw in which one person does not join, so the next reserve takes the place.
     */
    private function drawnOvertime(Carbon $day, string $purpose, int $count, bool $records): void
    {
        Carbon::setTestNow($day->copy()->setTime(17, 20));
        $overtime = app(PlanOvertime::class)->draw($this->supervisor, $this->project, $day, new OvertimePlan($purpose, '18:00'), $count);

        if ($records) {
            app(ChangeOvertime::class)->decline($this->supervisor, $overtime, $overtime->crew()->firstOrFail()->id, 'Ada acara keluarga');
        }

        $this->approve($overtime);

        if ($records) {
            $this->recordHours($overtime, []);
        }
    }

    private function approve(OvertimeAssignment $overtime): void
    {
        app(ChangeOvertime::class)->accept($this->supervisor, $overtime);
        app(ChangeOvertime::class)->submit($this->supervisor, $overtime);
        app(DecideApproval::class)->approve($this->manager, ApprovalRequest::query()->whereMorphedTo('approvable', $overtime)->firstOrFail()->id, 1);
    }

    /**
     * @param  array<int, string>  $earlier
     */
    private function recordHours(OvertimeAssignment $overtime, array $earlier): void
    {
        Carbon::setTestNow($overtime->work_date->copy()->setTime(18, 10));
        $ends = [];

        foreach ($overtime->crew()->get() as $index => $candidate) {
            $ends[$candidate->id] = $earlier[$index] ?? $overtime->planned_end;
        }

        app(RecordOvertimeHours::class)->handle($this->supervisor, $overtime, $ends);
    }

    private function picture(): UploadedFile
    {
        $image = imagecreatetruecolor(640, 400);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 226, 236, 236));
        imagestring($image, 5, 220, 180, 'CONTOH, BUKAN KTP ASLI', (int) imagecolorallocate($image, 10, 43, 43));
        ob_start();
        imagejpeg($image);

        return UploadedFile::fake()->createWithContent('ktp.jpg', (string) ob_get_clean());
    }

    private function user(string $name): User
    {
        return User::query()->where('email', "{$name}@connexis.test")->firstOrFail();
    }
}
