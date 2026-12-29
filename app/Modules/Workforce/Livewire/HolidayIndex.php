<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Models\Holiday;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Days on which work is paid as holiday work. The government announces them every year.
 */
class HolidayIndex extends Component
{
    use ShowsBusinessRules, WithPagination;

    public string $holiday_on = '';

    public string $name = '';

    public function save(): void
    {
        $this->authorize(WorkerAccess::SET_WAGES);
        $data = $this->validate([
            'holiday_on' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:80'],
        ], ['holiday_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.'], ['holiday_on' => 'tanggal', 'name' => 'nama hari libur']);

        $date = Carbon::createFromFormat('!Y-m-d', $data['holiday_on']);

        if (Holiday::query()->where('holiday_on', $date)->exists()) {
            $this->addError('holiday_on', 'Tanggal ini sudah ada di daftar.');

            return;
        }

        Holiday::query()->create(['holiday_on' => $date, 'name' => trim($data['name']), 'created_by' => auth()->id()]);

        $this->reset('holiday_on', 'name');
        $this->toast('Hari libur disimpan.');
    }

    public function delete(int $id): void
    {
        $this->authorize(WorkerAccess::SET_WAGES);
        Holiday::query()->findOrFail($id)->delete();

        $this->toast('Hari libur dihapus. Upah yang sudah diajukan tidak berubah.');
    }

    public function render(): View
    {
        $this->authorize('anywhere', WorkerAccess::VIEW);

        return view('workforce::workers.holidays', [
            'holidays' => Holiday::query()->orderByDesc('holiday_on')->paginate(30),
            'canManage' => auth()->user()->can(WorkerAccess::SET_WAGES),
        ])->title('Hari libur');
    }
}
