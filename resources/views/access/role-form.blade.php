<div>
    <x-page-head :title="$role?->label ?? 'Buat peran'" :back="route('roles.index')" back-label="Semua peran">
        <x-slot:intro>
            @if ($role?->isSuperAdministrator())
                Super Administrator selalu memegang semua izin, termasuk izin dari modul baru.
            @elseif (! $canManage)
                Hanya Super Administrator yang bisa mengubah izin.
            @else
                Perubahan izin langsung berlaku untuk semua orang yang memegang peran ini.
            @endif
        </x-slot:intro>

        @if ($canManage && $role && ! $role->is_system)
            <x-slot:actions>
                <button type="button" class="btn" x-on:click="$dispatch('confirm', {
                    title: @js("Hapus peran {$role->label}?"),
                    message: 'Peran hanya bisa dihapus jika tidak ada yang memakainya.',
                    action: 'Hapus peran',
                    run: () => $wire.delete(),
                })">Hapus peran</button>
            </x-slot:actions>
        @endif
    </x-page-head>

    <form novalidate wire:submit="save">
        <fieldset @disabled(! $canManage)>
            <x-panel class="mb-5">
                <div class="grid gap-4 p-[18px] desk:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                    <x-input label="Nama peran" name="label" wire:model="label" maxlength="100" required />
                    <x-input label="Keterangan" name="description" wire:model="description" maxlength="255" optional />
                </div>
            </x-panel>

            <x-panel title="Izin">
                <table class="data-table permission-table">
                    <thead>
                        <tr>
                            <th>Bidang</th>
                            @foreach ($abilities as $ability)
                                <th class="text-center!">{{ $ability->label() }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groups as $group)
                            <tr wire:key="group-{{ $group->key }}">
                                <td style="font-weight: 600">{{ $group->label }}</td>
                                @foreach ($abilities as $ability)
                                    @if ($group->has($ability))
                                        <td>
                                            <label class="flex min-h-10 items-center gap-2.5 desk:min-h-6 desk:justify-center">
                                                <input type="checkbox" class="check" value="{{ $group->permission($ability) }}" wire:model="permissions" aria-label="{{ $ability->label() }} {{ Str::lower($group->label) }}">
                                                <span class="desk:hidden" aria-hidden="true">{{ $ability->label() }}</span>
                                            </label>
                                        </td>
                                    @else
                                        <td></td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">Kelola berarti membuat, mengubah, dan membatalkan. Izin Lihat ikut diberikan bila salah satu izin lain dicentang.</p>

                @if ($canManage)
                    <x-form-actions :cancel="route('roles.index')" :label="$role ? 'Simpan perubahan' : 'Buat peran'" />
                @endif
            </x-panel>
        </fieldset>
    </form>
</div>
