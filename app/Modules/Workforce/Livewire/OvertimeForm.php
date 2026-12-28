<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Actions\PlanOvertime;
use App\Modules\Workforce\ClockTime;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\OvertimeMethod;
use App\Modules\Workforce\OvertimeOption;
use App\Modules\Workforce\OvertimePlan;
use App\Modules\Workforce\OvertimeRules;
use App\Modules\Workforce\Queries\OvertimeOptions;
use App\Modules\Workforce\Rules\TimeOfDay;
use App\Modules\Workforce\WorkDate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Chooses people for overtime, by a draw or by hand.
 */
class OvertimeForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Url(as: 'tanggal')]
    public string $work_date = '';

    public string $purpose = '';

    public string $until = '';

    public string $method = OvertimeMethod::Random->value;

    public string $count = '';

    /** @var list<int|string> */
    public array $picked = [];

    public function mount(OvertimeRules $rules): void
    {
        $day = WorkDate::parse($this->work_date) ?? today();
        $this->work_date = $day->toDateString();
        $this->until = ClockTime::write($rules->latestEnd($this->project, $day));
        $this->updatedWorkDate();
    }

    /**
     * The people who were there differ from day to day, and a draw makes no sense afterwards.
     */
    public function updatedWorkDate(): void
    {
        $this->picked = [];

        if (WorkDate::parse($this->work_date)?->isToday() !== true) {
            $this->method = OvertimeMethod::Manual->value;
        }
    }

    public function updatedUntil(): void
    {
        $time = ClockTime::parse($this->until);
        $this->until = $time === null ? $this->until : ClockTime::write($time);
    }

    public function save(PlanOvertime $overtime): void
    {
        $isDraw = $this->method === OvertimeMethod::Random->value;
        $data = $this->validate([
            'work_date' => ['required', 'date_format:Y-m-d'],
            'purpose' => ['required', 'string', 'max:200'],
            'until' => ['required', new TimeOfDay],
            'method' => ['required', Rule::enum(OvertimeMethod::class)],
            'count' => [Rule::requiredIf($isDraw), 'nullable', 'integer', 'between:1,500'],
            'picked' => [Rule::requiredIf(! $isDraw), 'array', 'max:500'],
            'picked.*' => ['integer'],
        ], [
            'work_date.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
            'picked.required' => 'Centang paling sedikit satu pekerja.',
            'count.between' => 'Isi jumlah orang antara 1 dan 500.',
        ], ['work_date' => 'tanggal', 'purpose' => 'pekerjaan', 'until' => 'jam selesai', 'count' => 'jumlah orang']);

        $day = Carbon::createFromFormat('!Y-m-d', $data['work_date']);
        $plan = new OvertimePlan(trim($data['purpose']), (string) ClockTime::parse($data['until']));
        $assignment = $isDraw
            ? $overtime->draw(auth()->user(), $this->project, $day, $plan, (int) $data['count'])
            : $overtime->pick(auth()->user(), $this->project, $day, $plan, array_values(array_map(intval(...), $data['picked'])));

        session()->flash('toast', $isDraw ? 'Undian selesai. Tanyakan kesediaan orang yang terpilih.' : 'Daftar disimpan. Catat kesediaan setiap orang.');
        $this->redirectRoute('workforce.overtime.show', [$this->project, $assignment]);
    }

    public function render(OvertimeOptions $options, OvertimeRules $rules): View
    {
        $day = WorkDate::parse($this->work_date);
        $until = ClockTime::parse($this->until);
        $isPossible = $day !== null && ! $day->isAfter(today());
        /** @var Collection<int, OvertimeOption> $everyone */
        $everyone = $isPossible ? $options->for($this->project, $day, $until ?? $rules->latestEnd($this->project, $day)) : collect();
        [$able, $unable] = $everyone->partition(fn (OvertimeOption $option): bool => $option->problem === null);

        return view('workforce::overtime.form', [
            'day' => $day,
            'isToday' => $day?->isToday() === true,
            'isPossible' => $isPossible,
            'isRecorded' => $isPossible && AttendanceSheet::query()->where(['project_id' => $this->project->id, 'work_date' => $day])->exists(),
            'able' => $able->sortBy(fn (OvertimeOption $option): array => [$option->declined !== null, $option->recentCount, mb_strtolower($option->worker->name)]),
            'unable' => $unable,
            'drawable' => $able->filter(fn (OvertimeOption $option): bool => $option->isDrawable())->count(),
            'days' => $options->lookbackDays($this->project, $day ?? today()),
            'latestEnd' => ClockTime::write($rules->latestEnd($this->project, $day ?? today())),
        ])->title('Atur lembur');
    }
}
