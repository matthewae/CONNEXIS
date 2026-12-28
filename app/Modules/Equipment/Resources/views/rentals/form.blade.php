@php
    $cancel = $rental ? route('equipment.rentals.show', [$project, $rental]) : route('equipment.rentals.index', $project);
@endphp

<div class="max-w-[960px]">
    <x-page-head :title="$rental ? 'Ubah sewa alat' : 'Buat sewa alat'" :back="$cancel" :back-label="$rental?->number ?? 'Sewa alat'">
        <x-slot:intro>Nilai di sini adalah perkiraan untuk disetujui. Biaya proyek dicatat menurut hari alat benar-benar ada di lokasi.</x-slot:intro>
    </x-page-head>

    <form novalidate wire:submit="save(true)" class="grid gap-5">
        <x-panel title="Vendor dan masa sewa">
            <div class="grid items-start gap-4 p-[18px] desk:grid-cols-2">
                <x-select label="Vendor" name="vendor_id" wire:model="vendor_id" :hint="$vendors->isEmpty() ? 'Belum ada vendor. Tambahkan dulu di menu Vendor.' : null" required>
                    <option value="">Pilih vendor</option>
                    @foreach ($vendors as $vendor)
                        <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                    @endforeach
                </x-select>
                <div class="grid items-start gap-4 desk:grid-cols-2">
                    <x-date-input label="Mulai" name="starts_on" wire:model="starts_on" />
                    <x-date-input label="Sampai" name="ends_on" wire:model="ends_on" />
                </div>
                <x-input label="Dikirim ke" name="delivery_address" wire:model="delivery_address" maxlength="300" field-class="desk:col-span-2" optional />
            </div>
        </x-panel>

        <x-panel title="Alat" class="overflow-visible!">
            @error('lines')
                <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560">{{ $message }}</p>
            @enderror
            <x-line-items
                source="rentable"
                id="source"
                :$options
                :blank="['quantity' => '1', 'duration' => '1', 'unit_price' => '', 'rate_basis' => 'month', 'notes' => '']"
                label="Tambah alat"
                group-label="Permintaan atau kategori"
                empty="Belum ada alat. Cari di kolom di atas. Yang diminta proyek tampil paling dulu."
                columns="desk:grid-cols-[80px_minmax(0,1fr)_90px_130px_minmax(120px,auto)]"
            >
                <x-line-field label="Unit" field="quantity" inputmode="numeric" is-first />
                <x-line-field label="Tarif per unit (Rp)" field="unit_price" inputmode="decimal" />
                <x-line-field label="Lama" field="duration" inputmode="decimal" />
                <x-line-field label="Dihitung" field="rate_basis">
                    <select :id="`line-${index}-rate_basis`" class="control" x-model="line.rate_basis">
                        @foreach ($bases as $basis)
                            <option value="{{ $basis->value }}">{{ $basis->label() }}</option>
                        @endforeach
                    </select>
                </x-line-field>
                <div class="grid content-start gap-1 max-desk:col-span-2 max-desk:grid-cols-[1fr_auto] desk:text-right">
                    <p class="text-sm text-muted" style="font-weight: 560">Jumlah harga</p>
                    <p class="flex items-center desk:min-h-10 desk:justify-end" style="font-weight: 640" x-text="rupiah(net(line))"></p>
                </div>
                <x-line-field label="Catatan (boleh kosong)" field="notes" field-class="col-span-full" maxlength="300" placeholder="Termasuk operator, solar ditanggung penyewa" />
                <x-slot:footer>
                    <x-line-totals field="mobilization_cost" label="Biaya mobilisasi dan demobilisasi (Rp)" gross="Sewa dan mobilisasi" is-extra :$taxModes :$taxRate :$taxPortion />
                </x-slot:footer>
            </x-line-items>
        </x-panel>

        <x-panel title="Syarat untuk vendor">
            <div class="p-[18px]">
                <x-field label="Operator, bahan bakar, perawatan, atau cara bayar" name="terms" hint="Dicetak di surat pesanan sewa." optional>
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
</div>
