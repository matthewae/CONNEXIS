@php
    $cancel = $order ? route('procurement.orders.show', [$project, $order]) : route('procurement.orders.index', $project);
@endphp

<div class="max-w-[960px]">
    <x-page-head
        :title="$order ? 'Ubah PO' : 'Buat PO'"
        :back="$cancel"
        :back-label="$order?->number ?? 'Pembelian'"
    >
        <x-slot:intro>PO berisi barang dari permintaan yang sudah disetujui. Satu PO bisa memenuhi beberapa permintaan, dan satu permintaan bisa dipenuhi beberapa PO.</x-slot:intro>
    </x-page-head>

    @if ($options === [])
        <x-panel>
            <x-empty title="Tidak ada barang yang perlu dibeli">
                Semua permintaan yang disetujui sudah dipesan, atau belum ada permintaan yang disetujui.
                <x-slot:actions><a href="{{ route('procurement.requisitions.index', $project) }}" class="btn">Lihat permintaan barang</a></x-slot:actions>
            </x-empty>
        </x-panel>
    @else
        <form novalidate wire:submit="save(true)" class="grid gap-5">
            <x-panel title="Vendor dan pengiriman">
                <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                    <x-select label="Vendor" name="vendor_id" wire:model="vendor_id" :hint="$vendors->isEmpty() ? 'Belum ada vendor. Tambahkan dulu di menu Vendor.' : null" required>
                        <option value="">Pilih vendor</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                        @endforeach
                    </x-select>
                    <div class="grid gap-4 desk:grid-cols-2">
                        <x-date-input label="Tanggal PO" name="ordered_on" wire:model="ordered_on" />
                        <x-date-input label="Kirim paling lambat" name="delivery_on" wire:model="delivery_on" optional />
                    </div>
                    <x-input label="Dikirim ke" name="delivery_address" wire:model="delivery_address" maxlength="300" field-class="desk:col-span-2" optional />
                </div>
            </x-panel>

            <x-panel title="Barang" class="overflow-visible!">
                @error('lines')
                    <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560">{{ $message }}</p>
                @enderror
                <x-line-items
                    source="orderable"
                    id="requisition_item_id"
                    :$options
                    :blank="['quantity' => '', 'unit_price' => '', 'discount_rate' => '0', 'notes' => '']"
                    label="Tambah barang dari permintaan"
                    group-label="Permintaan"
                    empty="Belum ada barang. Pilih dari permintaan yang sudah disetujui di kolom atas."
                    columns="desk:grid-cols-[110px_110px_minmax(0,1fr)_100px_minmax(110px,auto)]"
                >
                    <x-line-field label="Jumlah" field="quantity" inputmode="decimal" note="inBaseUnit(line)" is-first />
                    <x-line-unit />
                    <x-line-field label="Harga satuan (Rp)" field="unit_price" inputmode="decimal" />
                    <x-line-field label="Potongan (%)" field="discount_rate" inputmode="decimal" />
                    <div class="grid content-start gap-1 max-desk:col-span-2 max-desk:grid-cols-[1fr_auto] desk:text-right">
                        <p class="text-sm text-muted" style="font-weight: 560">Jumlah harga</p>
                        <p class="flex items-center desk:min-h-10 desk:justify-end" style="font-weight: 640" x-text="rupiah(net(line))"></p>
                    </div>
                    <x-slot:footer><x-line-totals :$taxModes :$taxRate :$taxPortion /></x-slot:footer>
                </x-line-items>
            </x-panel>

            <x-panel title="Syarat untuk vendor">
                <div class="p-[18px]">
                    <x-field label="Cara bayar, garansi, atau pesan lain" name="terms" hint="Dicetak di PO." optional>
                        <textarea id="terms" rows="3" maxlength="1000" wire:model="terms" class="control" aria-describedby="terms-note"></textarea>
                    </x-field>
                </div>
            </x-panel>

            <div class="flex flex-wrap items-center justify-end gap-2 max-desk:*:flex-1">
                <a href="{{ $cancel }}" class="btn">Batal</a>
                <button type="button" class="btn" wire:click="save(false)" wire:loading.attr="disabled" wire:target="save">Simpan dulu</button>
                <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan dan ajukan</button>
            </div>
        </form>
    @endif
</div>
