<div>
    <x-page-head :title="$project->name" :back="route('projects.index')" back-label="Semua proyek">
        @if ($canManage)
            <x-slot:actions><a href="{{ route('projects.edit', $project) }}" class="btn">Ubah proyek</a></x-slot:actions>
        @endif
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Folder' => $project->folder?->name,
            'Kode' => $project->code,
            'Pemberi kerja' => $project->client->name,
            'Jenis kontrak' => $project->contract_context->label(),
            'Nomor kontrak' => $project->contract_number,
            'Lokasi' => $project->location,
            'Jadwal' => $project->starts_on->translatedFormat('j M Y').' sampai '.($project->ends_on?->translatedFormat('j M Y') ?? 'belum ditentukan'),
        ] as $label => $value)
            @if ($value)
                <div>
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd style="font-weight: 640">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-project-status :status="$project->status" /></dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.62fr)_minmax(0,1fr)]">
        <x-panel title="Karyawan di proyek ini">
            @if ($canManage)
                <form novalidate wire:submit="assign" class="grid items-start gap-3 border-b border-line-soft bg-petrol-50 px-[18px] py-3.5 desk:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_auto]">
                    <x-select label="Karyawan" name="user_id" wire:model="user_id">
                        <option value="">Pilih karyawan</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>
                        @endforeach
                    </x-select>
                    <x-select label="Peran" name="role_id" wire:model="role_id">
                        <option value="">Pilih peran</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}">{{ $role->label }}</option>
                        @endforeach
                    </x-select>
                    <button type="submit" class="btn btn-main desk:mt-[25px]" wire:loading.attr="disabled" wire:target="assign">Tugaskan</button>
                </form>
            @endif

            @if ($members->isEmpty())
                <x-empty title="Belum ada karyawan">Orang dengan peran perusahaan tetap bisa membuka proyek ini.</x-empty>
            @else
                <table class="data-table">
                    <thead><tr><th>Nama</th><th>Peran di proyek</th>@if ($canManage)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
                    <tbody>
                        @foreach ($members as $member)
                            <tr wire:key="member-{{ $member->id }}">
                                <td>
                                    <span style="font-weight: 600">{{ $member->user->name }}</span>
                                    @unless ($member->user->is_active)
                                        <x-tag tone="bad" class="ml-1.5">Akun nonaktif</x-tag>
                                    @endunless
                                </td>
                                <td data-label="Peran di proyek">{{ $member->role->label }}</td>
                                @if ($canManage)
                                    <td class="row-actions desk:text-right">
                                        @if ($canManageCompany || $member->user->isNot(auth()->user()))
                                            <button type="button" class="btn btn-small max-desk:w-full" x-on:click="$dispatch('confirm', {
                                                title: @js("Hentikan penugasan {$member->user->name}?"),
                                                message: @js("Ia tidak lagi menjadi {$member->role->label} di proyek ini. Catatan yang pernah dibuatnya tetap tersimpan."),
                                                action: 'Hentikan penugasan',
                                                run: () => $wire.remove({{ $member->id }}),
                                            })">Hentikan</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-panel>

        <x-panel title="Modul">
            <ul class="rows">
                @foreach ($businessModules as $key => $module)
                    @php($enabledForCompany = $modules->isEnabledForCompany($key))
                    <li wire:key="module-{{ $key }}">
                        <label class="flex items-start gap-3.5">
                            <x-icon :name="$module->icon()" class="mt-0.5 text-petrol-600" />
                            <span class="min-w-0 flex-1">
                                <span class="block" style="font-weight: 600">{{ $module->name() }}</span>
                                <span class="block text-sm text-muted">{{ $enabledForCompany ? $module->description() : 'Sedang dimatikan untuk seluruh perusahaan.' }}</span>
                            </span>
                            @if ($canManage)
                                <x-switch toggle="toggleModule('{{ $key }}', $el.checked)" :checked="isset($activeModules[$key])" :disabled="! $enabledForCompany" />
                            @else
                                <x-tag :tone="isset($activeModules[$key]) ? 'good' : 'flat'">{{ isset($activeModules[$key]) ? 'Aktif' : 'Mati' }}</x-tag>
                            @endif
                        </label>
                    </li>
                @endforeach
            </ul>
            <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">
                @php($supporting = collect($activeModules)->filter->isSupporting()->map->name())
                @if ($supporting->isNotEmpty())
                    {{ $supporting->join(' dan ') }} ikut aktif karena dibutuhkan modul di atas.
                @endif
                Halaman setiap modul muncul di menu setelah modulnya selesai dibangun.
            </p>
        </x-panel>
    </div>
</div>
