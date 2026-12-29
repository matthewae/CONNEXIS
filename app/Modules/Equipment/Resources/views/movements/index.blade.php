<div>
    <x-page-head title="Serah terima alat" :back="route('equipment.site.index', $project)" back-label="Alat">
        <x-slot:intro>Semua perpindahan, perbaikan, dan laporan alat di proyek ini.</x-slot:intro>
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nomor, alat, atau nama orang</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_170px]">
                <label for="type" class="mb-1 block text-sm text-muted" style="font-weight: 560">Jenis catatan</label>
                <select id="type" wire:model="type" class="control">
                    <option value="">Semua</option>
                    @foreach ($types as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:w-full"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($movements->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada catatan yang cocok' : 'Belum ada serah terima'">
                @if ($isFiltered)
                    Ubah kata pencarian atau jenisnya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @else
                    Catatan muncul di sini setelah alat datang, dipinjam, atau diperbaiki.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Catatan</th><th>Tanggal</th><th>Alat</th><th>Keterangan</th></tr></thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr wire:key="movement-{{ $movement->id }}">
                            <td>
                                <a href="{{ $movement->url($project) }}" class="link">{{ $movement->type->label() }}</a>
                                @if ($movement->isCancelled())
                                    <x-tag class="ml-1.5">Dibatalkan</x-tag>
                                @endif
                                <span class="block text-sm text-muted">{{ $movement->number }}</span>
                            </td>
                            <td data-label="Tanggal" class="desk:whitespace-nowrap">{{ $movement->moved_on->translatedFormat('j M Y') }}</td>
                            <td data-label="Alat" class="desk:whitespace-nowrap">{{ $movement->items_count }} unit</td>
                            <td data-label="Keterangan"><span class="min-w-0 break-words">{{ $movement->summary() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $movements->links() }}
        @endif
    </x-panel>
</div>
