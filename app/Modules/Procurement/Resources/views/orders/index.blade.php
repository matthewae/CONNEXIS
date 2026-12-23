@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Procurement\PurchaseOrderType;
@endphp

<div>
    <x-page-head title="Pembelian" :back="route('projects.show', $project)" :back-label="$project->name">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('procurement.orders.direct', $project) }}" class="btn">Catat beli tunai</a>
                <a href="{{ route('procurement.orders.create', $project) }}" class="btn btn-main"><x-icon name="plus" /> Buat PO</a>
            </x-slot:actions>
        @endif
    </x-page-head>

    @if ($waitingCount > 0)
        <p class="mb-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">
            <span class="flag" style="font-weight: 600">{{ $waitingCount }} barang sudah disetujui dan belum dipesan</span>
            <a href="{{ route('procurement.orders.create', $project) }}" class="text-safety-ink underline" style="font-weight: 640">Pilih barangnya</a>
        </p>
    @endif

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nomor, vendor, atau nama barang</label>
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

        @if ($orders->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada pembelian yang cocok' : 'Belum ada pembelian'">
                @if ($isFiltered)
                    Ubah kata pencarian atau statusnya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @else
                    PO dibuat dari permintaan barang yang sudah disetujui. Belanja kecil di toko dicatat sebagai beli tunai.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Pembelian</th><th>Tanggal</th><th>Barang</th>@if ($canSeePrices)<th class="text-right!">Jumlah akhir</th>@endif<th>Status</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr wire:key="order-{{ $order->id }}">
                            <td>
                                <a href="{{ route('procurement.orders.show', [$project, $order]) }}" class="link">{{ $order->number }}</a>
                                <span class="block text-sm text-muted">{{ $order->vendor->name }}{{ $order->type === PurchaseOrderType::Direct ? ', beli tunai' : '' }}</span>
                            </td>
                            <td data-label="Tanggal"><span>{{ $order->ordered_on->translatedFormat('j M Y') }}@if ($order->isLate())<span class="flag block text-sm">Terlambat dikirim</span>@endif</span></td>
                            <td data-label="Barang">{{ $order->items_count }} jenis</td>
                            @if ($canSeePrices)
                                <td data-label="Jumlah akhir" class="desk:text-right">{{ IndonesianNumber::rupiah($order->grand_total) }}</td>
                            @endif
                            <td data-label="Status"><x-tag :tone="$order->status->tone()">{{ $order->status->label() }}</x-tag></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $orders->links() }}
        @endif
    </x-panel>
</div>
