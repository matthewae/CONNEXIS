<div class="max-w-[960px]">
    <x-page-head title="Catat beli tunai" :back="route('procurement.orders.index', $project)" back-label="Pembelian">
        <x-slot:intro>Untuk barang yang sudah dibeli dan dibayar di toko, paling banyak {{ $limit }} sekali belanja. Barangnya langsung masuk stok.</x-slot:intro>
    </x-page-head>

    <form novalidate wire:submit="save" class="grid gap-5" x-data="{ busy: false }" x-on:file-busy="busy = $event.detail">
        <x-panel title="Toko dan bon">
            <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                <x-select label="Toko" name="vendor_id" wire:model="vendor_id" :hint="$vendors->isEmpty() ? 'Belum ada toko. Tambahkan dulu di menu Vendor.' : null">
                    <option value="">Pilih toko</option>
                    @foreach ($vendors as $vendor)
                        <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                    @endforeach
                </x-select>
                <x-date-input label="Tanggal beli" name="ordered_on" wire:model="ordered_on" />
                @if ($warehouses === [])
                    <p class="text-sm text-muted desk:col-span-2">Barang masuk ke Gudang proyek, yang dibuat dengan sendirinya.</p>
                @else
                    <x-select label="Masuk ke gudang" name="warehouse_id" wire:model="warehouse_id">
                        @foreach ($warehouses as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-select>
                @endif
                <x-file-input label="Foto bon atau nota" name="file" :$accept :$maxBytes :hint="$needsReceipt ? null : 'Boleh kosong.'" field-class="desk:col-span-2" />
            </div>
        </x-panel>

        <x-panel title="Barang" class="overflow-visible!">
            @error('lines')
                <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560">{{ $message }}</p>
            @enderror
            <x-line-items
                source="purchasable"
                id="choice"
                :$options
                :blank="['quantity' => '', 'unit_price' => '', 'discount_rate' => '0']"
                group-label="Permintaan atau kategori"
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

        <div class="flex flex-wrap items-center justify-end gap-2 max-desk:*:flex-1">
            <a href="{{ route('procurement.orders.index', $project) }}" class="btn">Batal</a>
            <button type="submit" class="btn btn-main" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save">Simpan dan masukkan stok</button>
        </div>
    </form>
</div>
