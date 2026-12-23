<div>
    <x-page-head title="Gudang dan stok" :back="route('projects.show', $project)" :back-label="$project->name">
        @if ($canManage)
            <x-slot:actions>@include('inventory::record-menu')</x-slot:actions>
        @endif
    </x-page-head>

    @include('inventory::tabs', ['current' => 'documents'])

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nomor, pekerjaan, atau barang</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_170px]">
                <label for="type" class="mb-1 block text-sm text-muted" style="font-weight: 560">Jenis</label>
                <select id="type" wire:model="type" class="control">
                    <option value="">Semua jenis</option>
                    @foreach ($types as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:w-full"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($documents->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada transaksi yang cocok' : 'Belum ada transaksi'">
                @if ($isFiltered)
                    Ubah kata pencarian atau jenisnya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @else
                    Barang keluar, barang kembali, pindah gudang, dan hasil hitung stok tercatat di sini.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Transaksi</th><th>Tanggal</th><th>Gudang</th><th>Barang</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($documents as $document)
                        <tr wire:key="document-{{ $document->id }}">
                            <td>
                                <a href="{{ route('inventory.documents.show', [$project, $document]) }}" class="link">{{ $document->number }}</a>
                                <span class="block text-sm break-words text-muted">{{ collect([$document->type->label(), $document->work_area])->filter()->join(', ') }}</span>
                            </td>
                            <td data-label="Tanggal">{{ $document->occurred_on->translatedFormat('j M Y') }}</td>
                            <td data-label="Gudang">{{ $document->warehouse->label() }}{{ $document->destination ? " ke {$document->destination->label()}" : '' }}</td>
                            <td data-label="Barang">{{ $document->items_count }} jenis</td>
                            <td data-label="Status"><x-tag :tone="$document->status->tone()">{{ $document->status->label() }}</x-tag></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $documents->links() }}
        @endif
    </x-panel>

    @if ($canManage)
        @include('inventory::record-dialog')
    @endif
</div>
