<div class="max-w-[960px]">
    <x-page-head
        :title="$project ? 'Pengaturan proyek' : 'Pengaturan'"
        :back="$project ? route('projects.show', $project) : null"
        :back-label="$project?->name"
    >
        <x-slot:intro>{{ $project ? 'Proyek ini mengikuti pengaturan perusahaan, kecuali yang diatur berbeda di sini.' : 'Berlaku untuk semua proyek. Setiap perubahan punya tanggal mulai, jadi catatan lama tetap memakai aturan pada masanya.' }}</x-slot:intro>
    </x-page-head>

    <x-nav.tabs :$project />

    <div class="grid gap-5">
        @foreach ($groups as $group => $definitions)
            <x-panel :title="$group" wire:key="group-{{ Str::slug($group) }}">
                <ul class="rows">
                    @foreach ($definitions as $setting)
                        @php
                            $history = $settings->history($setting->key, $project?->id);
                            $entry = $settings->effective($setting->key, $project?->id, $today);
                            $scheduled = $history->filter(fn ($item) => $item->effective_from->toDateString() > $today)->reverse();
                            $follows = $project && $entry?->value === null;
                        @endphp
                        <li wire:key="setting-{{ $setting->key }}" class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                            <div class="min-w-0 flex-[1_1_300px]">
                                <p style="font-weight: 600">{{ $setting->label }}</p>
                                @if ($setting->hint)
                                    <p class="max-w-[62ch] text-sm text-muted">{{ $setting->hint }}</p>
                                @endif
                                @foreach ($scheduled as $item)
                                    <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                        <span>Mulai {{ $item->effective_from->translatedFormat('j M Y') }}: <b>{{ $item->value === null ? 'mengikuti perusahaan' : $setting->format($item->value) }}</b></span>
                                        <button type="button" class="link" x-on:click="$dispatch('confirm', {
                                            title: 'Batalkan jadwal perubahan?',
                                            message: @js("{$setting->label} tetap memakai nilai yang sekarang."),
                                            action: 'Batalkan jadwal',
                                            run: () => $wire.cancel({{ $item->id }}),
                                        })">Batalkan</button>
                                    </p>
                                @endforeach
                            </div>
                            <div class="flex items-start gap-4 max-desk:w-full max-desk:justify-between">
                                <div class="desk:text-right">
                                    <p class="break-all" style="font-weight: 640">{{ $setting->format($settings->get($setting->key, $project)) }}</p>
                                    <p class="text-sm text-muted">
                                        @if ($follows)
                                            Mengikuti perusahaan
                                        @elseif ($entry)
                                            Sejak {{ $entry->effective_from->translatedFormat('j M Y') }}
                                        @else
                                            Nilai awal
                                        @endif
                                    </p>
                                </div>
                                <button type="button" class="btn btn-small" wire:click="edit('{{ $setting->key }}')" aria-label="Ubah {{ Str::lower($setting->label) }}">Ubah</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-panel>
        @endforeach
    </div>

    <x-dialog name="setting" :title="$current?->label ?? 'Ubah pengaturan'">
        @if ($current)
            <form novalidate wire:submit="save" x-data="{ follows: $wire.entangle('follows_company') }">
                <div class="grid gap-4 p-[18px]">
                    @if ($project)
                        <fieldset class="grid gap-2">
                            <legend class="mb-1.5 text-sm text-muted" style="font-weight: 560">Untuk proyek ini</legend>
                            <label class="flex items-center gap-2.5"><input type="radio" class="check" name="scope" x-on:change="follows = false" :checked="! follows"> Pakai nilai sendiri</label>
                            <label class="flex items-center gap-2.5"><input type="radio" class="check" name="scope" x-on:change="follows = true" :checked="follows"> Ikuti perusahaan ({{ $current->format($settings->get($current->key)) }})</label>
                        </fieldset>
                    @endif

                    <div x-show="! follows" class="grid gap-4">
                        @switch($current->type)
                            @case(App\Core\Settings\SettingType::TimeRange)
                                <div class="grid grid-cols-2 gap-4">
                                    <x-input label="Mulai" name="value" wire:model="value" inputmode="decimal" placeholder="07.00" maxlength="5" />
                                    <x-input label="Selesai" name="until" wire:model="until" inputmode="decimal" placeholder="17.00" maxlength="5" />
                                </div>
                                @break
                            @case(App\Core\Settings\SettingType::Weekday)
                            @case(App\Core\Settings\SettingType::Choice)
                            @case(App\Core\Settings\SettingType::YesNo)
                                <x-select label="Nilai" name="value" wire:model="value">
                                    @foreach ($current->type->options($current) as $option => $label)
                                        <option value="{{ $option }}">{{ $label }}</option>
                                    @endforeach
                                </x-select>
                                @break
                            @case(App\Core\Settings\SettingType::Percentage)
                                <x-input label="Persen" name="value" wire:model="value" inputmode="decimal" maxlength="6" :hint="$current->hint" />
                                @break
                            @default
                                <x-input :label="$current->unit ? 'Nilai ('.$current->unit.')' : 'Nilai'" name="value" wire:model="value" maxlength="120" :hint="$current->hint" />
                        @endswitch
                    </div>

                    <x-date-input label="Mulai berlaku" name="effective_from" wire:model="effective_from" hint="Slip dan laporan yang sudah final tidak ikut berubah." />

                    @if ($needs_confirmation)
                        <div class="rounded-control bg-safety-wash px-3.5 py-3 text-safety-ink">
                            <p>{{ $current->warning }}</p>
                            <label class="mt-2 flex items-start gap-2.5" style="font-weight: 600"><input type="checkbox" class="check mt-0.5" wire:model="confirmed"> Saya sudah memeriksanya dan tetap ingin memakai nilai ini.</label>
                            @error('confirmed') <p class="mt-1 text-sm text-bad" style="font-weight: 560">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
                </footer>
            </form>
        @endif
    </x-dialog>
</div>
