@php
    use App\Modules\Equipment\Livewire\UnitIndex;
@endphp

<div class="max-w-[820px]">
    <x-page-head title="Catat alat milik sendiri" :back="route('equipment.units.index')" back-label="Daftar alat">
        <x-slot:intro>Untuk alat yang sudah dimiliki perusahaan sebelum memakai aplikasi ini. Alat yang dibeli atau disewa lewat aplikasi masuk sendiri saat diterima.</x-slot:intro>
    </x-page-head>

    @if ($options === [])
        <x-panel>
            <x-empty title="Belum ada jenis alat di katalog">
                Tambahkan jenisnya dulu di menu Katalog barang, lalu pilih cara mencatat per unit.
                @can('open-catalog')
                    <x-slot:actions><a href="{{ route('catalog.index') }}" class="btn btn-main">Buka katalog</a></x-slot:actions>
                @endcan
            </x-empty>
        </x-panel>
    @else
        <form novalidate wire:submit="save" class="grid gap-5">
            <x-panel title="Alat">
                <div class="grid items-start gap-4 p-[18px] desk:grid-cols-2">
                    <x-select label="Jenis alat" name="item_id" wire:model="item_id" hint="Jenis yang belum ada ditambahkan di katalog." required>
                        <option value="">Pilih jenis alat</option>
                        @foreach (collect($options)->groupBy('group') as $group => $items)
                            <optgroup label="{{ $group }}">
                                @foreach ($items as $item)
                                    <option value="{{ $item['id'] }}">{{ $item['name'] }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-select>
                    <x-input label="Merek, tipe, atau tahun" name="description" wire:model="description" maxlength="200" placeholder="Tiger TRE-75, 2023" optional />
                    <x-input label="Jumlah unit" name="count" inputmode="numeric" wire:model="count" hint="Setiap unit mendapat kode sendiri." />
                    <x-field label="Nomor seri atau nomor inventaris" name="serial_numbers" hint="Satu nomor per baris, urut sesuai unitnya." optional>
                        <textarea id="serial_numbers" rows="3" wire:model="serial_numbers" class="control" aria-describedby="serial_numbers-note" @error('serial_numbers') aria-invalid="true" @enderror></textarea>
                    </x-field>
                    @if ($canSetCost)
                        <x-input label="Harga perolehan per unit (Rp)" name="acquisition_cost" inputmode="decimal" wire:model="acquisition_cost" hint="Hanya dilihat yang berhak melihat harga internal." optional />
                    @endif
                </div>
            </x-panel>

            <x-panel title="Keadaan sekarang">
                <div class="grid items-start gap-4 p-[18px] desk:grid-cols-3">
                    <x-select label="Lokasi" name="place" wire:model="place" required>
                        @unless ($canUseStore)
                            <option value="">Pilih proyek</option>
                        @else
                            <option value="{{ UnitIndex::STORE }}">Gudang perusahaan</option>
                        @endunless
                        @foreach ($projects as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}</option>
                        @endforeach
                    </x-select>
                    <x-select label="Kondisi" name="condition" wire:model="condition">
                        @foreach ($conditions as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-date-input label="Ada di lokasi sejak" name="moved_on" wire:model="moved_on" hint="Pemakaian bisa diisi mulai tanggal ini." />
                    <x-input label="Catatan" name="notes" wire:model="notes" maxlength="500" field-class="desk:col-span-3" optional />
                </div>
            </x-panel>

            <div class="flex justify-end gap-2 max-desk:*:flex-1">
                <a href="{{ route('equipment.units.index') }}" class="btn">Batal</a>
                <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
            </div>
        </form>
    @endif
</div>
