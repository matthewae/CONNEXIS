<div>
    <x-page-head title="Katalog barang">
        <x-slot:intro>Material dan alat yang dipakai di semua proyek. Satu barang cukup dicatat sekali.</x-slot:intro>
        <x-slot:actions>
            <a href="{{ route('catalog.lists') }}" class="btn">Kategori dan satuan</a>
            @if ($canManage)
                <a href="{{ route('catalog.create') }}" class="btn btn-main"><x-icon name="plus" /> Tambah barang</a>
            @endif
        </x-slot:actions>
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nama, kode, atau spesifikasi</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_150px]">
                <label for="kind" class="mb-1 block text-sm text-muted" style="font-weight: 560">Jenis</label>
                <select id="kind" wire:model="kind" class="control">
                    <option value="">Semua jenis</option>
                    @foreach ($kinds as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-[1_1_150px]">
                <label for="category" class="mb-1 block text-sm text-muted" style="font-weight: 560">Kategori</label>
                <select id="category" wire:model="category" class="control">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex min-h-10 items-center gap-2"><input type="checkbox" class="check" wire:model="with_inactive"> Termasuk yang nonaktif</label>
            <button type="submit" class="btn max-desk:w-full"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($items->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada barang yang cocok' : 'Belum ada barang'">
                @if ($isFiltered)
                    Coba kata yang lebih pendek, atau tampilkan semuanya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @elseif ($canManage && $categories->isEmpty())
                    Buat kategori lebih dulu, misalnya Semen atau Besi beton, lalu tambahkan barangnya.
                    <x-slot:actions><a href="{{ route('catalog.lists') }}" class="btn btn-main">Buat kategori</a></x-slot:actions>
                @elseif ($canManage)
                    Tambahkan material dan alat yang biasa dipakai di proyek.
                @else
                    Petugas pengadaan atau administrator yang mengisi katalog.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Barang</th><th>Kategori</th><th>Satuan</th><th>Cara mencatat</th></tr></thead>
                <tbody>
                    @foreach ($items as $item)
                        <tr wire:key="item-{{ $item->id }}">
                            <td>
                                <a href="{{ route('catalog.show', $item) }}" class="link">{{ $item->name }}</a>
                                @unless ($item->is_active)
                                    <x-tag class="ml-1.5">Nonaktif</x-tag>
                                @endunless
                                <span class="block text-sm text-muted">{{ $item->code }}@if ($item->specification), {{ Str::limit($item->specification, 70) }}@endif</span>
                            </td>
                            <td data-label="Kategori"><span>{{ $item->category->name }} <span class="block text-sm text-muted">{{ $item->category->kind->label() }}</span></span></td>
                            <td data-label="Satuan">{{ $item->unit->symbol }}</td>
                            <td data-label="Cara mencatat">{{ $item->tracking->label() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $items->links() }}
        @endif
    </x-panel>
</div>
