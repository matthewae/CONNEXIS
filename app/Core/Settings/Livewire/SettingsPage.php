<?php

namespace App\Core\Settings\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Actions\ChangeSetting;
use App\Core\Settings\Models\Setting;
use App\Core\Settings\SettingCatalog;
use App\Core\Settings\Settings;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Settings of the company, or the deviations of one project when it is opened from that project.
 */
class SettingsPage extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?Project $project = null;

    #[Locked]
    public string $editing = '';

    public string $value = '';

    public string $until = '';

    public string $effective_from = '';

    public bool $follows_company = false;

    public bool $needs_confirmation = false;

    public bool $confirmed = false;

    public function mount(?Project $project = null): void
    {
        $this->project = $project?->exists ? $project : null;
        $this->ensureAllowed();
    }

    public function edit(string $key, SettingCatalog $catalog, Settings $settings): void
    {
        $this->ensureAllowed();
        abort_unless($catalog->has($key), 404);

        $this->reset('value', 'until', 'follows_company', 'needs_confirmation', 'confirmed');
        $this->resetValidation();
        $this->editing = $key;
        $this->effective_from = today()->toDateString();
        [$this->value, $this->until] = $catalog->get($key)->type->toInput($settings->get($key, $this->project));

        $this->dispatch('open-dialog', name: 'setting');
    }

    public function save(ChangeSetting $change, SettingCatalog $catalog): void
    {
        $setting = $catalog->get($this->editing);
        $followsCompany = $this->project !== null && $this->follows_company;

        $this->validate([
            ...$followsCompany ? [] : $setting->type->rules($setting),
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ], [
            'value.regex' => 'Tulis jam seperti 07.00.',
            'until.regex' => 'Tulis jam seperti 17.00.',
            'effective_from.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['value' => 'nilai', 'until' => 'jam selesai', 'effective_from' => 'tanggal mulai berlaku']);

        $value = $followsCompany ? null : $setting->type->fromInput($this->value, $this->until);

        if (is_array($value) && $value['from'] >= $value['until']) {
            $this->addError('until', 'Jam selesai harus setelah jam mulai.');

            return;
        }

        if ($setting->needsConfirmation($value) && ! $this->confirmed) {
            $this->needs_confirmation = true;
            $this->addError('confirmed', 'Centang persetujuan ini untuk melanjutkan.');

            return;
        }

        $change->handle(auth()->user(), $setting->key, $this->project, $value, Carbon::createFromFormat('!Y-m-d', $this->effective_from));

        $this->dispatch('close-dialog', name: 'setting');
        $this->toast("{$setting->label} disimpan.");
    }

    public function cancel(int $id, ChangeSetting $change): void
    {
        $entry = Setting::query()->where('project_id', $this->project?->id)->findOrFail($id);
        $change->cancel(auth()->user(), $entry);

        $this->toast('Jadwal perubahan dibatalkan.');
    }

    public function render(SettingCatalog $catalog, Settings $settings): View
    {
        $this->ensureAllowed();

        return view('settings.index', [
            'groups' => $catalog->groups(perProjectOnly: $this->project !== null),
            'settings' => $settings,
            'today' => today()->toDateString(),
            'current' => $this->editing === '' ? null : $catalog->get($this->editing),
        ])->title($this->project === null ? 'Pengaturan' : 'Pengaturan proyek');
    }

    private function ensureAllowed(): void
    {
        $this->project === null
            ? $this->authorize('settings.manage')
            : $this->authorize('projects.manage', $this->project);
    }
}
