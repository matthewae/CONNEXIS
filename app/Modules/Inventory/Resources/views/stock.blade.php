@php
    use App\Core\Support\IndonesianNumber;
@endphp

<div>
    <x-page-head title="Gudang dan stok" :back="route('projects.show', $project)" :back-label="$project->name">
        @if ($canManage)
            <x-slot:actions>@include('inventory::record-menu')</x-slot:actions>
        @endif
    </x-page-head>

    @include('inventory::tabs', ['current' => 'stock'])

    @if ($lowCount > 0 && ! $only_low)
        <p class="mb-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">
            <span class="flag" style="font-weight: 600">{{ $lowCount }} barang sudah mencapai batas paling sedikit</span>
            <button type="button" class="text-safety-ink underline" style="font-weight: 640" wire:click="$set('only_low', true)">Tampilkan barangnya</button>
        </p>
    @endif

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nama atau kode barang</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_190px]">
                <label for="warehouse_id" class="mb-1 block text-sm text-muted" style="font-weight: 560">Gudang</label>
                <select id="warehouse_id" wire:model="warehouse_id" class="control">
                    <option value="">Semua gudang</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->label() }}{{ $warehouse->is_active ? '' : ', ditutup' }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:flex-1"><x-icon name="search" /> Tampilkan</button>
            @if ($canManage)
                <button type="button" class="btn max-desk:flex-1" x-on:click="$dispatch('open-dialog', { name: 'warehouses' })">Atur gudang</button>
            @endif
        </form>

        @if ($balances->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada barang yang cocok' : 'Belum ada stok'">
                @if ($isFiltered)
                    Ubah pencariannya, atau tampilkan semua barang.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @else
                    Stok bertambah saat barang pembelian diterima. Barang yang sudah ada sebelumnya dicatat sebagai stok awal.
                    @if ($canManage && $project->status->isOpen())
                        <x-slot:actions><a href="{{ route('inventory.documents.create', [$project, 'stok-awal']) }}" class="btn">Catat stok awal</a></x-slot:actions>
                    @endif
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Barang</th>
                        @if ($warehouses->count() > 1)
                            <th>Gudang</th>
                        @endif
                        <th class="text-right!">Stok</th>
                        <th class="text-right!">Batas paling sedikit</th>
                        @if ($canSeePrices)
                            <th class="text-right!">Nilai</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($balances as $balance)
                        <tr wire:key="balance-{{ $balance->id }}">
                            <td>
                                <span style="font-weight: 600">{{ $balance->item->name }}</span>
                                <span class="block text-sm text-muted">{{ $balance->item->code }}, {{ $balance->item->category->name }}</span>
                            </td>
                            @if ($warehouses->count() > 1)
                                <td data-label="Gudang">{{ $balance->warehouse->label() }}</td>
                            @endif
                            <td data-label="Stok" class="desk:text-right"><span @class(['flag' => $balance->isLow()]) style="font-weight: 640">{{ IndonesianNumber::format($balance->quantity) }} {{ $balance->item->unit->symbol }}</span></td>
                            <td data-label="Batas paling sedikit" class="desk:text-right">
                                @if (in_array($balance->warehouse_id, $manageable, true))
                                    <button type="button" class="link" wire:click="editMinimum({{ $balance->id }})" aria-label="Atur batas paling sedikit {{ $balance->item->name }}">{{ $balance->minimum_quantity === null ? 'Atur' : IndonesianNumber::format($balance->minimum_quantity).' '.$balance->item->unit->symbol }}</button>
                                @else
                                    {{ $balance->minimum_quantity === null ? '' : IndonesianNumber::format($balance->minimum_quantity).' '.$balance->item->unit->symbol }}
                                @endif
                            </td>
                            @if ($canSeePrices)
                                <td data-label="Nilai" class="desk:text-right">{{ IndonesianNumber::rupiah($balance->value) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $balances->links() }}
        @endif
    </x-panel>

    @if ($canManage)
        @include('inventory::record-dialog')

        <x-dialog name="minimum" title="Batas paling sedikit">
            <form novalidate wire:submit="saveMinimum">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Saat stok {{ $editing?->item->name }} mencapai batas ini, pengelola gudang diberi tahu dan barangnya ditandai. Kosongkan bila tidak perlu dipantau.</p>
                    <x-input :label="'Batas ('.($editing?->item->unit->symbol ?? 'satuan').')'" name="minimum" wire:model="minimum" inputmode="decimal" autocomplete="off" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="saveMinimum">Simpan batas</button>
                </footer>
            </form>
        </x-dialog>

        <x-dialog name="warehouses" title="Gudang">
            <div class="rows">
                @forelse ($warehouses as $warehouse)
                    <div wire:key="warehouse-{{ $warehouse->id }}" class="flex items-center justify-between gap-3">
                        <span><span style="font-weight: 600">{{ $warehouse->label() }}</span>@unless ($warehouse->is_active)<x-tag class="ml-1.5">Ditutup</x-tag>@endunless</span>
                        @if (in_array($warehouse->id, $manageable, true))
                            <button type="button" class="btn btn-small" wire:click="editWarehouse({{ $warehouse->id }})">Ubah</button>
                        @endif
                    </div>
                @empty
                    <p class="text-muted">Belum ada gudang. Gudang proyek dibuat dengan sendirinya saat barang pertama masuk, atau tambahkan sendiri di sini.</p>
                @endforelse
            </div>
            <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                <button type="button" class="btn btn-main" wire:click="createWarehouse"><x-icon name="plus" /> Tambah gudang</button>
            </footer>
        </x-dialog>

        <x-dialog name="warehouse" :title="$editingId ? 'Ubah gudang' : 'Tambah gudang'">
            <form novalidate wire:submit="saveWarehouse">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Nama gudang" name="name" wire:model="name" maxlength="100" placeholder="Gudang lapangan" />
                    @if ($editingId)
                        <label class="flex items-center gap-3"><input type="checkbox" role="switch" class="switch" wire:model="is_active"> Masih dipakai</label>
                    @elseif ($canManageCentral)
                        <label class="flex items-start gap-3"><input type="checkbox" role="switch" class="switch mt-0.5" wire:model="is_central"> <span>Gudang pusat<span class="block text-sm text-muted">Isinya bisa dipakai semua proyek, dan hanya terlihat oleh pemegang peran perusahaan.</span></span></label>
                    @endif
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="saveWarehouse">Simpan gudang</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
