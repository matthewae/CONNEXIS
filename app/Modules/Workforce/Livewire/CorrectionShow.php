<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Modules\Workforce\Models\AttendanceCorrection;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CorrectionShow extends Component
{
    #[Locked]
    public Project $project;

    #[Locked]
    public AttendanceCorrection $correction;

    public function render(): View
    {
        abort_unless($this->correction->project_id === $this->project->id, 404);

        return view('workforce::corrections.show', [
            'lines' => $this->correction->lines()->with('worker.position')->get(),
        ])->title($this->correction->loadMissing('requester')->approvalLabel());
    }
}
