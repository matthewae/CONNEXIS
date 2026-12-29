@php
    use App\Core\Support\IndonesianNumber;
@endphp

<div>
    <x-page-head title="Pekerja">
        <x-slot:intro>Satu orang cukup didaftarkan sekali, lalu bisa bekerja di beberapa proyek.</x-slot:intro>
        <x-slot:actions>
            <a href="{{ route('workforce.positions.index') }}" class="btn">Jabatan</a>
            <a href="{{ route('workforce.holidays.index') }}" class="btn">Hari libur</a>
            @if ($canManage)
                <a href="{{ route('workforce.workers.create') }}" class="btn btn-main"><x-icon name="plus" /> Daftarkan pekerja</a>
            @endif
        </x-slot:actions>
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="grid grid-cols-2 items-end gap-3 border-b border-line-soft px-[18px] py-3.5 desk:flex desk:flex-wrap" role="search">
            <div class="max-desk:col-span-2 desk:flex-[2_1_200px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nama, nomor, atau telepon</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="desk:flex-[1_1_130px]">
                <label for="class" class="mb-1 block text-sm text-muted" style="font-weight: 560">Golongan</label>
                <select id="class" wire:model="class" class="control">
                    <option value="">Semua</option>
                    @foreach ($classes as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="desk:flex-[1_1_150px]">
                <label for="position" class="mb-1 block text-sm text-muted" style="font-weight: 560">Jabatan</label>
                <select id="position" wire:model="position" class="control">
                    <option value="">Semua</option>
                    @foreach ($positions as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="max-desk:col-span-2 desk:flex-[1_1_170px]">
                <label for="project" class="mb-1 block text-sm text-muted" style="font-weight: 560">Proyek</label>
                <select id="project" wire:model="project" class="control">
                    <option value="">Semua proyek</option>
                    @foreach ($projects as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex min-h-10 items-center gap-2 max-desk:col-span-2"><input type="checkbox" class="check" wire:model="with_inactive"> Termasuk yang nonaktif</label>
            <button type="submit" class="btn max-desk:col-span-2"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($workers->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada pekerja yang cocok' : 'Belum ada pekerja'">
                @if ($isFiltered)
                    Coba kata yang lebih pendek, atau tampilkan semuanya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @elseif ($canManage)
                    Daftarkan pekerja lebih dulu. Setelah masuk ke proyek, namanya muncul di absensi.
                    <x-slot:actions><a href="{{ route('workforce.workers.create') }}" class="btn btn-main">Daftarkan pekerja</a></x-slot:actions>
                @else
                    Pekerja di proyek Anda akan tampil di sini setelah didaftarkan.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Pekerja</th><th>Golongan</th><th>Jabatan</th><th>Proyek</th>
                        @if ($rates !== null)
                            <th class="text-right!">Tarif harian</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($workers as $worker)
                        <tr wire:key="worker-{{ $worker->id }}">
                            <td>
                                <a href="{{ route('workforce.workers.show', $worker) }}" class="link">{{ $worker->name }}</a>
                                @unless ($worker->is_active)
                                    <x-tag class="ml-1.5">Nonaktif</x-tag>
                                @endunless
                                <span class="block text-sm text-muted">{{ $worker->code }}@if ($worker->phone), {{ $worker->phone }}@endif</span>
                            </td>
                            <td data-label="Golongan">{{ $worker->class->label() }}</td>
                            <td data-label="Jabatan">{{ $worker->position->name }}</td>
                            <td data-label="Proyek"><span class="min-w-0 break-words">{{ $worker->crews->map(fn ($crew) => $crew->project->name)->join(', ') ?: 'Belum di proyek' }}</span></td>
                            @if ($rates !== null)
                                <td data-label="Tarif harian" class="desk:text-right">
                                    @if (! isset($rates[$worker->id]))
                                        <span class="text-muted">Akses terbatas</span>
                                    @elseif ($rates[$worker->id] === '')
                                        <span class="flag">Belum diisi</span>
                                    @else
                                        {{ IndonesianNumber::rupiah($rates[$worker->id]) }}
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $workers->links() }}
        @endif
    </x-panel>
</div>
