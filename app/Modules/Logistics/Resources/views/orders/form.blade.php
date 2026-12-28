@php
    $cancel = $order ? route('logistics.orders.show', [$project, $order]) : route('logistics.orders.index', $project);
    $title = $order ? "Ubah {$order->number}" : ($canSeeRates ? 'Buat order angkutan' : 'Minta angkutan');
@endphp

<div class="max-w-[960px]">
    <x-page-head :$title :back="$cancel" :back-label="$order?->number ?? 'Angkutan'">
        <x-slot:intro>
            @if ($canSeeRates)
                Volume di sini adalah perkiraan untuk disetujui. Biaya proyek dicatat menurut volume yang benar-benar diangkut.
            @else
                Tulis apa yang perlu diangkut. Petugas Logistik mengisi pelaksana dan tarifnya, lalu mengajukannya untuk disetujui.
            @endif
        </x-slot:intro>
    </x-page-head>

    <form novalidate wire:submit="save({{ $canSeeRates ? 'true' : 'false' }})" class="grid gap-5">
        <x-panel title="Rute dan jadwal">
            <div class="grid items-start gap-4 p-[18px] desk:grid-cols-2">
                <x-select label="Jenis angkutan" name="transport_type_id" wire:model="transport_type_id" required>
                    <option value="">Pilih jenis</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->id }}">{{ $type->name }}</option>
                    @endforeach
                </x-select>
                <x-date-input label="Tanggal diangkut" name="transported_on" wire:model="transported_on" hint="Bila berlangsung beberapa hari, buat satu order per minggu supaya biayanya tercatat tepat waktu." />
                <x-input label="Dari" name="origin" wire:model="origin" maxlength="200" list="places" autocomplete="off" placeholder="Lokasi muat" />
                <x-input label="Ke" name="destination" wire:model="destination" maxlength="200" list="places" autocomplete="off" placeholder="Lokasi bongkar" />
                <datalist id="places">
                    @foreach ($places as $place)
                        <option value="{{ $place }}"></option>
                    @endforeach
                </datalist>
            </div>
        </x-panel>

        <x-panel title="Muatan">
            @error('lines')
                <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560">{{ $message }}</p>
            @enderror
            <x-line-items
                :$blank
                label="Tambah muatan"
                row-label="Muatan"
                empty="Belum ada muatan. Tambahkan paling sedikit satu."
                :columns="$canSeeRates ? 'desk:grid-cols-[minmax(0,2fr)_90px_120px_140px_minmax(110px,auto)]' : 'desk:grid-cols-[minmax(0,2fr)_120px_160px]'"
            >
                <x-line-field label="Yang diangkut" field="description" field-class="max-desk:col-span-2" maxlength="100" list="loads" placeholder="Tanah galian" is-first />
                <x-line-field label="Volume" field="quantity" inputmode="decimal" />
                <x-line-field label="Satuan" field="unit_id">
                    <select :id="`line-${index}-unit_id`" class="control" x-model="line.unit_id" x-on:change="clearError(index, 'unit_id')">
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" :selected="String(line.unit_id) === '{{ $unit->id }}'">{{ $unit->symbol }}</option>
                        @endforeach
                    </select>
                </x-line-field>
                @if ($canSeeRates)
                    <x-line-field label="Tarif per satuan (Rp)" field="unit_price" inputmode="decimal" />
                    <div class="grid content-start gap-1 max-desk:justify-items-end desk:text-right">
                        <p class="text-sm text-muted" style="font-weight: 560">Jumlah</p>
                        <p class="flex min-h-10 items-center desk:justify-end" style="font-weight: 640" x-text="rupiah(net(line))"></p>
                    </div>
                @endif
                <x-slot:footer>
                    @if ($canSeeRates)
                        <p class="flex items-baseline justify-between gap-4 border-t border-line-soft bg-petrol-50 px-[18px] py-3.5" aria-live="polite"><span style="font-weight: 640">Perkiraan biaya</span><span class="text-lg" style="font-weight: 680" x-text="rupiah(totals({ mode: 'none', rate: '0', portion: [1, 1] }).grand)"></span></p>
                    @endif
                    <p class="rounded-b-panel border-t border-line-soft px-[18px] py-3 text-sm text-muted">Nama muatan tampil di rekap untuk klien, jadi jangan tulis nama vendor atau harga di sana. Pakai satuan rit, m³, ton, atau lainnya sesuai cara menghitungnya.</p>
                </x-slot:footer>
            </x-line-items>
            <datalist id="loads">
                @foreach ($loads as $load)
                    <option value="{{ $load }}"></option>
                @endforeach
            </datalist>
        </x-panel>

        <x-panel title="{{ $canSeeRates ? 'Pelaksana' : 'Penanggung jawab' }}">
            <div class="grid items-start gap-4 p-[18px] desk:grid-cols-2">
                @if ($canSeeRates)
                    <x-select label="Diangkut oleh" name="vendor_id" wire:model="vendor_id" hint="Tarifnya sudah termasuk pajak, bila ada. Untuk kendaraan sendiri, isi biaya solar dan sopirnya." field-class="desk:col-span-2" required>
                        <option value="">Pilih pelaksana</option>
                        <option value="own">Kendaraan sendiri</option>
                        @foreach ($vendors as $group => $members)
                            <optgroup label="{{ $group }}">
                                @foreach ($members as $vendor)
                                    <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-select>
                @endif
                <x-input label="Penanggung jawab" name="responsible_name" wire:model="responsible_name" maxlength="100" hint="Yang mengawasi muat atau bongkar di lapangan." />
                <x-input label="Nomor kendaraan" name="vehicle_number" wire:model="vehicle_number" maxlength="100" hint="Bisa juga diisi saat volumenya dicatat." optional />
                <x-input label="Nomor PO" name="purchase_order_reference" wire:model="purchase_order_reference" maxlength="60" hint="Bila mengangkut barang dari sebuah pembelian." optional />
                <x-input label="Catatan untuk sopir" name="notes" wire:model="notes" maxlength="500" hint="Dicetak di order angkutan." optional />
            </div>
        </x-panel>

        <div class="flex flex-wrap items-center justify-end gap-2 max-desk:*:flex-1">
            <a href="{{ $cancel }}" class="btn">Batal</a>
            @if ($canSeeRates)
                <button type="button" class="btn" wire:click="save(false)" wire:loading.attr="disabled" wire:target="save">Simpan dulu</button>
                <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan dan ajukan</button>
            @else
                <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">{{ $order ? 'Simpan' : 'Kirim permintaan' }}</button>
            @endif
        </div>
    </form>
</div>
