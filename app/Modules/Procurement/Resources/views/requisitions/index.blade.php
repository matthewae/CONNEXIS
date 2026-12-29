<div>
    <x-page-head title="Permintaan barang" :back="route('projects.show', $project)" :back-label="$project->name">
        <x-slot:intro>Barang yang dibutuhkan proyek. Barang baru dibeli setelah permintaannya disetujui.</x-slot:intro>
        @if ($canManage)
            <x-slot:actions><a href="{{ route('procurement.requisitions.create', $project) }}" class="btn btn-main"><x-icon name="plus" /> Buat permintaan</a></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nomor, kebutuhan, atau nama barang</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_170px]">
                <label for="status" class="mb-1 block text-sm text-muted" style="font-weight: 560">Status</label>
                <select id="status" wire:model="status" class="control">
                    <option value="">Selain yang dibatalkan</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:w-full"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($requisitions->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada permintaan yang cocok' : 'Belum ada permintaan barang'">
                @if ($isFiltered)
                    Ubah kata pencarian atau statusnya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @elseif ($canManage)
                    Tulis barang yang dibutuhkan di lapangan, lalu ajukan untuk disetujui.
                @else
                    Permintaan dari lapangan akan tampil di sini.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Permintaan</th><th>Barang</th><th>Dibutuhkan</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($requisitions as $requisition)
                        <tr wire:key="requisition-{{ $requisition->id }}">
                            <td>
                                <a href="{{ route('procurement.requisitions.show', [$project, $requisition]) }}" class="link">{{ $requisition->purpose }}</a>
                                <span class="block text-sm text-muted">{{ $requisition->number }}, {{ $requisition->requester->name }}</span>
                            </td>
                            <td data-label="Barang"><span>{{ Str::limit($requisition->items->take(2)->map(fn ($line) => $line->item->name)->implode(', '), 70) }}@if ($requisition->items->count() > 2) <span class="text-muted">dan {{ $requisition->items->count() - 2 }} lagi</span>@endif</span></td>
                            <td data-label="Dibutuhkan"><span @class(['flag' => $requisition->isUrgent()])>{{ $requisition->needed_on->translatedFormat('j M Y') }}</span></td>
                            <td data-label="Status"><x-tag :tone="$requisition->status->tone()">{{ $requisition->status->label() }}</x-tag></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $requisitions->links() }}
        @endif
    </x-panel>
</div>
