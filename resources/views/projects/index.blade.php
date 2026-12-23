<div>
    <x-page-head title="Proyek">
        <x-slot:actions>
            @can('projects.manage')
                <a href="{{ route('projects.create') }}" class="btn btn-main"><x-icon name="plus" /> Buat proyek</a>
            @endcan
        </x-slot:actions>
    </x-page-head>

    <x-panel>
        @if (! $hasAnyProject)
            @can('projects.manage')
                <x-empty title="Belum ada proyek">
                    Buat proyek pertama, lalu tugaskan karyawan yang boleh membukanya.
                    <x-slot:actions><a href="{{ route('projects.create') }}" class="btn btn-main">Buat proyek</a></x-slot:actions>
                </x-empty>
            @else
                <x-empty title="Anda belum ditugaskan ke proyek">Minta manajer proyek atau administrator menugaskan Anda.</x-empty>
            @endcan
        @else
            <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
                <div class="flex-[1_1_180px]">
                    <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari proyek</label>
                    <input id="search" type="search" wire:model="search" placeholder="Nama, kode, atau lokasi" class="control">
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

            @if ($projects->isEmpty())
                <x-empty title="Tidak ada proyek yang cocok">
                    Ubah kata pencarian atau tampilkan semua status.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                </x-empty>
            @else
                <table class="data-table">
                    <thead><tr><th>Proyek</th><th>Pemberi kerja</th><th>Jadwal</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($projects as $project)
                            <tr wire:key="project-{{ $project->id }}">
                                <td>
                                    <a href="{{ route('projects.show', $project) }}" class="link">{{ $project->name }}</a>
                                    <span class="block text-sm text-muted">{{ $project->code }}@if ($project->location), {{ $project->location }}@endif</span>
                                </td>
                                <td data-label="Pemberi kerja">{{ $project->client->name }}</td>
                                <td data-label="Jadwal" class="desk:whitespace-nowrap">{{ $project->starts_on->translatedFormat('j M Y') }} sampai {{ $project->ends_on?->translatedFormat('j M Y') ?? 'belum ditentukan' }}</td>
                                <td data-label="Status"><x-project-status :status="$project->status" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $projects->links() }}
            @endif
        @endif
    </x-panel>
</div>
