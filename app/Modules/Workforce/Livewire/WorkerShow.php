<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Documents\DocumentFileType;
use App\Core\Documents\Models\PersonalFile;
use App\Core\Documents\Rules\AllowedDocumentFile;
use App\Core\Documents\UploadLimit;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Workforce\Actions\SaveWorker;
use App\Modules\Workforce\Actions\SetWorkerRate;
use App\Modules\Workforce\Actions\WorkerFiles;
use App\Modules\Workforce\Actions\WorkerIdentities;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Models\WorkerRate;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\Queries\CashAdvances;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkerFileKind;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class WorkerShow extends Component
{
    use ShowsBusinessRules, WithFileUploads;

    private const RECENT_DAYS = 14;

    private const RECENT_WAGES = 8;

    #[Locked]
    public Worker $worker;

    public string $daily_rate = '';

    public string $rate_project_id = '';

    public string $effective_from = '';

    public string $identity_number = '';

    public string $address = '';

    public string $kind = WorkerFileKind::IdentityCard->value;

    public ?TemporaryUploadedFile $file = null;

    public string $note = '';

    #[Locked]
    public ?int $removing = null;

    public string $remove_reason = '';

    public function mount(): void
    {
        $this->effective_from = today()->toDateString();
    }

    public function saveRate(SetWorkerRate $set): void
    {
        $data = $this->validate([
            'daily_rate' => ['required', new IndonesianDecimal(max: '100000000', exclusiveMin: true)],
            'rate_project_id' => ['nullable', Rule::exists('projects', 'id')],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ], ['effective_from.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.'],
            ['daily_rate' => 'tarif harian', 'effective_from' => 'tanggal mulai berlaku']);

        $set->handle(
            auth()->user(),
            $this->worker,
            (string) IndonesianNumber::parse($data['daily_rate']),
            Carbon::createFromFormat('!Y-m-d', $data['effective_from']),
            $data['rate_project_id'] === '' ? null : Project::query()->findOrFail($data['rate_project_id']),
        );

        $this->reset('daily_rate');
        $this->toast('Tarif harian disimpan.');
    }

    public function cancelRate(int $id, SetWorkerRate $set): void
    {
        $set->cancel(auth()->user(), $this->worker->rates()->findOrFail($id));

        $this->toast('Tarif yang dijadwalkan dibatalkan.');
    }

    /**
     * The values go straight to the screen and are never kept in the state of the page.
     *
     * @return array{number: ?string, address: ?string}
     */
    public function revealIdentity(WorkerIdentities $identities): array
    {
        return $identities->reveal(auth()->user(), $this->worker);
    }

    public function editIdentity(WorkerIdentities $identities, WorkerAccess $access): void
    {
        $this->resetValidation();
        $this->reset('identity_number', 'address');

        if ($this->worker->identity()->exists()) {
            $values = $identities->reveal(auth()->user(), $this->worker);
            $this->identity_number = (string) $values['number'];
            $this->address = (string) $values['address'];
        } else {
            $access->ensure(auth()->user(), WorkerAccess::MANAGE, $this->worker);
        }

        $this->dispatch('open-dialog', name: 'identity');
    }

    public function saveIdentity(WorkerIdentities $identities): void
    {
        $this->identity_number = preg_replace('/[\s.\-]/', '', $this->identity_number) ?? '';
        $data = $this->validate([
            'identity_number' => ['required_without:address', 'nullable', 'digits:16'],
            'address' => ['nullable', 'string', 'max:300'],
        ], [
            'identity_number.digits' => 'NIK terdiri dari 16 angka.',
            'identity_number.required_without' => 'Isi NIK atau alamatnya.',
        ], ['identity_number' => 'NIK', 'address' => 'alamat']);

        $identities->save(auth()->user(), $this->worker, $data['identity_number'] ?: null, $data['address'] ?: null);

        $this->reset('identity_number', 'address');
        $this->dispatch('close-dialog', name: 'identity');
        $this->dispatch('identity-changed');
        $this->toast('NIK dan alamat disimpan.');
    }

    public function addFile(WorkerFiles $files, UploadLimit $limit): void
    {
        $data = $this->validate([
            'kind' => ['required', Rule::enum(WorkerFileKind::class)],
            'file' => ['required', 'file', 'max:'.$limit->kilobytes(), new AllowedDocumentFile(viewableOnly: true)],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['file.required' => 'Pilih berkasnya dulu, lalu tunggu sampai selesai diunggah.'], ['kind' => 'jenis berkas', 'file' => 'berkas', 'note' => 'keterangan']);

        $kind = WorkerFileKind::from($data['kind']);
        $files->add(auth()->user(), $this->worker, $kind, $data['file'], $data['note'] ?: null);

        $this->reload("{$kind->label()} disimpan dalam bentuk terenkripsi.");
    }

    public function askToRemove(int $id): void
    {
        $this->removing = $id;
        $this->reset('remove_reason');
        $this->resetValidation();
        $this->dispatch('open-dialog', name: 'remove-file');
    }

    public function removeFile(WorkerFiles $files): void
    {
        $data = $this->validate(['remove_reason' => ['required', 'string', 'max:300']], attributes: ['remove_reason' => 'alasan']);

        $files->remove(auth()->user(), $this->worker, $this->worker->files()->findOrFail($this->removing), $data['remove_reason']);

        $this->reload('Berkas dihapus dari server.');
    }

    public function setActive(bool $isActive, SaveWorker $save): void
    {
        $save->setActive(auth()->user(), $this->worker, $isActive);

        $this->reload($isActive ? "{$this->worker->name} aktif lagi. Tambahkan ke proyek supaya muncul di absensi." : "{$this->worker->name} dinonaktifkan dan keluar dari semua proyek.");
    }

    public function render(WorkerAccess $access, UploadLimit $limit): View
    {
        $user = auth()->user();
        abort_unless($access->visible($user)->whereKey($this->worker->id)->exists(), 404);

        $canManage = $access->allows($user, WorkerAccess::MANAGE, $this->worker);
        $canSeePersonal = $access->allows($user, WorkerAccess::SEE_PERSONAL_DATA, $this->worker);
        $canSeeWages = $access->allows($user, WorkerAccess::SEE_WAGES, $this->worker);
        $rates = $canSeeWages ? $this->visibleRates($access) : new Collection;
        $projects = $access->projects($user, WorkerAccess::VIEW);
        $wageProjects = $access->projects($user, WorkerAccess::SEE_WAGES)->select('id');

        return view('workforce::workers.show', [
            'canManage' => $canManage,
            'canSwitch' => $access->holds($user, WorkerAccess::MANAGE),
            'canSeePersonal' => $canSeePersonal,
            'hasIdentity' => $this->worker->identity()->exists(),
            'canSeeWages' => $canSeeWages,
            'canSetWages' => $access->holds($user, WorkerAccess::SET_WAGES),
            'rates' => $rates,
            'currentRateIds' => $this->currentIds($rates),
            'rateProjects' => $access->holds($user, WorkerAccess::SET_WAGES) ? Project::query()->open()->orderBy('name')->get(['id', 'name']) : [],
            'crews' => $this->worker->crews()->whereIn('project_id', $projects->clone()->select('id'))->with('project')->orderByDesc('joined_on')->orderByDesc('id')->get(),
            'attendances' => $this->worker->attendances()->whereIn('project_id', $projects->clone()->select('id'))->with('project')->orderByDesc('work_date')->limit(self::RECENT_DAYS)->get(),
            'owed' => $canSeeWages ? CashAdvances::total(app(CashAdvances::class)->open([$this->worker->id])) : null,
            'advances' => $canSeeWages ? $this->worker->cashAdvances()->whereIn('project_id', $wageProjects->clone())->withRepaid()->with('project')->orderByDesc('requested_on')->orderByDesc('id')->limit(self::RECENT_WAGES)->get() : new Collection,
            'payslips' => $canSeeWages ? $this->recentPayslips($wageProjects) : new Collection,
            'files' => $this->worker->files()->with('uploader')->latest('id')->get(),
            'readable' => fn (PersonalFile $file): bool => $canSeePersonal || ($canManage && $file->uploaded_by === $user->id),
            'kinds' => WorkerFileKind::cases(),
            'accept' => DocumentFileType::accept(viewableOnly: true),
            'maxBytes' => $limit->bytes(),
        ])->title($this->worker->loadMissing('position')->name);
    }

    /**
     * General rates, plus those of projects in which the user may see wages.
     *
     * @return Collection<int, WorkerRate>
     */
    private function visibleRates(WorkerAccess $access): Collection
    {
        return $this->worker->rates()
            ->with('project')
            ->where(fn (Builder $query) => $query
                ->whereNull('project_id')
                ->orWhereIn('project_id', $access->projects(auth()->user(), WorkerAccess::SEE_WAGES)->select('id')))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  Builder<Project>  $projects
     * @return Collection<int, Payslip>
     */
    private function recentPayslips(Builder $projects): Collection
    {
        return $this->worker->payslips()
            ->whereHas('period', fn (Builder $query) => $query->whereIn('project_id', $projects->clone())->whereNot('status', PayrollStatus::Cancelled))
            ->with('period.project')
            ->latest('id')
            ->limit(self::RECENT_WAGES)
            ->get();
    }

    /**
     * For the company and for each project, the newest rate that has started.
     *
     * @param  Collection<int, WorkerRate>  $rates
     * @return list<int>
     */
    private function currentIds(Collection $rates): array
    {
        return array_values($rates
            ->reject(fn (WorkerRate $rate): bool => $rate->isScheduled())
            ->unique('project_id')
            ->map(fn (WorkerRate $rate): int => $rate->id)
            ->all());
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('workforce.workers.show', $this->worker);
    }
}
