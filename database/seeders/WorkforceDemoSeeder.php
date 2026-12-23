<?php

namespace Database\Seeders;

use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Workforce\Actions\ChangeCrew;
use App\Modules\Workforce\Actions\RecordAttendance;
use App\Modules\Workforce\Actions\RequestCorrection;
use App\Modules\Workforce\Actions\SaveWorker;
use App\Modules\Workforce\Actions\SetWorkerRate;
use App\Modules\Workforce\Actions\WorkerFiles;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WorkerClass;
use App\Modules\Workforce\WorkerFileKind;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Sample workers with two weeks of attendance. Everyone is made up, and the identity numbers start with
 * 99, which is not a province.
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

    public function run(): void
    {
        if (Worker::query()->exists()) {
            return;
        }

        $this->project = Project::query()->where('code', 'RUKO-TS')->firstOrFail();
        $this->administrator = $this->user('hrd');
        $this->supervisor = $this->user('pengawas');
        $this->manager = $this->user('manajer');
        $crew = $this->workers();

        $days = array_values(array_filter(
            array_map(fn (int $daysAgo): Carbon => today()->subDays($daysAgo), range(1, 12)),
            fn (Carbon $day): bool => ! $day->isSunday(),
        ));

        try {
            foreach (array_reverse($days, preserve_keys: true) as $index => $day) {
                $this->attendance($crew, $day, $index + 1);
            }
        } finally {
            Carbon::setTestNow();
        }

        $this->corrections($crew);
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
