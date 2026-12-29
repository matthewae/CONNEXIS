<div>
    <x-page-head title="Proyek">
        <x-slot:actions>
            @if ($canManage)
                @if ($hasAnyProject)
                    <button type="button" class="btn" wire:click="editFolder"><x-icon name="folder" /> Buat folder</button>
                @endif
                <a href="{{ route('projects.create') }}" class="btn btn-main"><x-icon name="plus" /> Buat proyek</a>
            @endif
        </x-slot:actions>
    </x-page-head>

    <x-panel>
        @if (! $hasAnyProject)
            @if ($canManage)
                <x-empty title="Belum ada proyek">
                    Buat proyek pertama, lalu tugaskan karyawan yang boleh membukanya.
                    <x-slot:actions><a href="{{ route('projects.create') }}" class="btn btn-main">Buat proyek</a></x-slot:actions>
                </x-empty>
            @else
                <x-empty title="Anda belum ditugaskan ke proyek">Minta manajer proyek atau administrator menugaskan Anda.</x-empty>
            @endif
        @else
            <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
                <div class="flex-[1_1_180px]">
                    <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari proyek</label>
                    <input id="search" type="search" wire:model="search" placeholder="Nama, folder, kode, atau lokasi" class="control">
                </div>
                <div class="flex-[0_1_180px]">
                    <label for="status" class="mb-1 block text-sm text-muted" style="font-weight: 560">Status</label>
                    <select id="status" wire:model="status" wire:change="filter" class="control">
                        <option value="">Semua status</option>
                        @foreach (App\Core\Projects\ProjectStatus::cases() as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn"><x-icon name="search" /> Cari</button>
            </form>

            @if ($groups->isEmpty())
                <x-empty title="Tidak ada proyek yang cocok">
                    Ubah kata pencarian atau tampilkan semua status.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                </x-empty>
            @else
                <table class="data-table">
                    <thead><tr><th>Proyek</th><th>Pemberi kerja</th><th>Jadwal</th><th>Status</th></tr></thead>
                    @foreach ($groups as $group)
                        @if ($group->folder === null)
                            <tbody wire:key="project-{{ $group->projects->first()->id }}">
                                <x-project-row :project="$group->projects->first()" />
                            </tbody>
                        @else
                            {{-- What is open stays open on this device. While searching, every folder shows what it found. --}}
                            <tbody wire:key="folder-{{ $group->folder->id }}-{{ $isFiltered ? 'found' : 'all' }}" x-data="{ isOpen: {{ $isFiltered ? 'true' : "\$persist(false).as('folder.{$group->folder->id}')" }} }">
                                <tr>
                                    <td>
                                        <span class="flex items-start gap-3">
                                            <x-icon name="folder" class="mt-0.5 text-petrol-600" />
                                            <span class="min-w-0">
                                                <button type="button" class="link text-left" style="font-weight: 640" x-on:click="isOpen = ! isOpen" :aria-expanded="isOpen">{{ $group->folder->name }}</button>
                                                <span class="block text-sm text-muted">{{ $group->projects->count() }} proyek{{ $isFiltered ? ' yang cocok' : '' }}<span x-text="isOpen ? '' : ', buka untuk melihat isinya'"></span></span>
                                            </span>
                                        </span>
                                    </td>
                                    <td data-label="Pemberi kerja">{{ $group->clients() }}</td>
                                    <td data-label="Jadwal" class="desk:whitespace-nowrap">{{ $group->startsOn()->translatedFormat('j M Y') }} sampai {{ $group->endsOn()?->translatedFormat('j M Y') ?? 'belum ditentukan' }}</td>
                                    <td data-label="Status">
                                        <span class="flex flex-wrap justify-end gap-1.5 desk:justify-start">
                                            @if ($group->statuses()->count() === 1)
                                                <x-project-status :status="$group->projects->first()->status" />
                                            @else
                                                {{ $group->statuses()->map(fn ($count, $status) => $count.' '.Str::lower(App\Core\Projects\ProjectStatus::from($status)->label()))->join(', ') }}
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                                @foreach ($group->projects as $project)
                                    <x-project-row :$project is-nested x-cloak x-show="isOpen" wire:key="project-{{ $project->id }}" />
                                @endforeach
                                @if ($canManage || $seesCosts($group))
                                    <tr x-cloak x-show="isOpen">
                                        <td colspan="4" class="desk:pl-[52px]!">
                                            <span class="flex flex-wrap gap-2">
                                                @if ($seesCosts($group))
                                                    <a href="{{ route('folders.costs.index', $group->folder) }}" class="btn btn-small"><x-icon name="cash" size="16" /> Rekap biaya</a>
                                                @endif
                                                @if ($canManage)
                                                    <a href="{{ route('projects.create', ['folder' => $group->folder->id]) }}" class="btn btn-small"><x-icon name="plus" size="16" /> Proyek di folder ini</a>
                                                    <button type="button" class="btn btn-small" wire:click="editFolder({{ $group->folder->id }})">Atur folder</button>
                                                    <button type="button" class="btn btn-small" x-on:click="$dispatch('confirm', {
                                                        title: @js("Hapus folder {$group->folder->name}?"),
                                                        message: 'Hanya foldernya yang dihapus. Proyek di dalamnya tetap ada dan tampil sendiri di daftar.',
                                                        action: 'Hapus folder',
                                                        run: () => $wire.deleteFolder({{ $group->folder->id }}),
                                                    })">Hapus folder</button>
                                                @endif
                                            </span>
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        @endif
                    @endforeach
                </table>
                {{ $groups->links() }}
            @endif
        @endif
    </x-panel>

    @if (count($emptyFolders))
        <x-panel title="Folder kosong" class="mt-5">
            <ul class="rows">
                @foreach ($emptyFolders as $folder)
                    <li wire:key="empty-{{ $folder->id }}" class="flex flex-wrap items-center justify-between gap-3">
                        <span class="min-w-0 flex-[1_1_220px] break-words" style="font-weight: 600">{{ $folder->name }}</span>
                        <span class="flex flex-wrap gap-2">
                            <a href="{{ route('projects.create', ['folder' => $folder->id]) }}" class="btn btn-small"><x-icon name="plus" size="16" /> Proyek di folder ini</a>
                            <button type="button" class="btn btn-small" wire:click="editFolder({{ $folder->id }})">Atur folder</button>
                            <button type="button" class="btn btn-small" wire:click="deleteFolder({{ $folder->id }})">Hapus folder</button>
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-panel>
    @endif

    @if ($canManage)
        <x-dialog name="folder" :title="$folderId ? 'Atur folder' : 'Buat folder'">
            <form novalidate wire:submit="saveFolder">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Nama folder" name="folderName" wire:model="folderName" maxlength="150" hint="Contoh: Revitalisasi Sekolah Alam" required />
                    @if (count($choices))
                        <fieldset>
                            <legend class="mb-1 text-sm text-muted" style="font-weight: 560">Proyek di folder ini <span class="font-normal">(boleh kosong)</span></legend>
                            <ul class="max-h-[40dvh] overflow-y-auto rounded-control border border-line-strong">
                                @foreach ($choices as $choice)
                                    <li wire:key="choice-{{ $choice->id }}" class="border-b border-line-soft last:border-b-0">
                                        <label class="flex items-start gap-3 px-3 py-2.5">
                                            <input type="checkbox" class="check mt-0.5" value="{{ $choice->id }}" wire:model="folderProjects">
                                            <span class="min-w-0"><span class="block break-words">{{ $choice->name }}</span><span class="block text-sm text-muted">{{ $choice->code }}</span></span>
                                        </label>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="mt-1 text-sm text-muted">Proyek yang sudah ada di folder lain tidak tampil di sini.</p>
                        </fieldset>
                    @endif
                </div>
                <x-form-actions label="Simpan folder" />
            </form>
        </x-dialog>
    @endif
</div>
