<div class="max-w-[760px]">
    <x-page-head
        :title="$item ? 'Ubah barang' : 'Tambah barang'"
        :back="$item ? route('catalog.show', $item) : route('catalog.index')"
        :back-label="$item?->name ?? 'Katalog barang'"
    />

    <form novalidate wire:submit="save" class="panel">
        <div class="grid gap-4 p-[18px] desk:grid-cols-2">
            <x-input label="Nama barang" name="name" wire:model="name" maxlength="150" placeholder="Semen Portland 50 kg" field-class="desk:col-span-2" required />
            <x-select label="Kategori" name="item_category_id" wire:model="item_category_id" required>
                <option value="">Pilih kategori</option>
                @foreach ($kinds as $kind)
                    @if ($categories->has($kind->value))
                        <optgroup label="{{ $kind->label() }}">
                            @foreach ($categories[$kind->value] as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                @endforeach
            </x-select>
            <x-input label="Kode" name="code" wire:model="code" maxlength="30" hint="Kosongkan untuk dibuatkan kode berurutan." optional />
            <x-select label="Satuan dasar" name="unit_id" wire:model="unit_id" hint="Stok dan harga dihitung dalam satuan ini." field-class="desk:col-span-2" required>
                <option value="">Pilih satuan</option>
                @foreach ($units as $unit)
                    <option value="{{ $unit->id }}">{{ $unit->symbol }}{{ $unit->name === Str::ucfirst($unit->symbol) ? '' : " ({$unit->name})" }}</option>
                @endforeach
            </x-select>

            <x-field label="Spesifikasi" name="specification" hint="Merek, ukuran, mutu, atau nomor SNI." optional class="desk:col-span-2">
                <textarea id="specification" name="specification" rows="3" maxlength="1000" wire:model="specification" class="control" aria-describedby="specification-note"></textarea>
            </x-field>
        </div>

        <fieldset class="border-t border-line-soft p-[18px]">
            <legend class="float-left mb-2.5 w-full" style="font-weight: 640">Satuan beli</legend>
            <p class="clear-both mb-3 max-w-[60ch] text-sm text-muted">Isi bila barang dibeli dalam satuan lain. Contohnya, besi dibeli per batang tetapi stoknya dihitung per kg.</p>
            <div class="grid gap-3">
                @foreach ($conversions as $index => $conversion)
                    <div wire:key="conversion-{{ $index }}" class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-start gap-3">
                        <x-select label="1 satuan" name="conversions.{{ $index }}.unit_id" wire:model="conversions.{{ $index }}.unit_id">
                            <option value="">Pilih satuan</option>
                            @foreach ($units as $unit)
                                <option value="{{ $unit->id }}">{{ $unit->symbol }}</option>
                            @endforeach
                        </x-select>
                        <x-input label="Berisi (satuan dasar)" name="conversions.{{ $index }}.factor" wire:model="conversions.{{ $index }}.factor" inputmode="decimal" placeholder="50" />
                        <button type="button" class="btn btn-plain mt-[25px] px-2" wire:click="removeConversion({{ $index }})" aria-label="Hapus satuan beli ini"><x-icon name="close" /></button>
                    </div>
                @endforeach
                <div><button type="button" class="btn btn-small" wire:click="addConversion"><x-icon name="plus" /> Tambah satuan beli</button></div>
            </div>
        </fieldset>

        <fieldset class="border-t border-line-soft p-[18px]">
            <legend class="float-left mb-2.5 w-full" style="font-weight: 640">Cara mencatat</legend>
            <div class="clear-both grid gap-2.5">
                @foreach ($trackingOptions as $option)
                    <label class="flex items-start gap-2.5">
                        <input type="radio" class="check mt-0.5" name="tracking" value="{{ $option->value }}" wire:model="tracking">
                        <span>{{ $option->label() }}<span class="block text-sm text-muted">{{ $option->description() }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        @if ($item)
            <div class="border-t border-line-soft p-[18px]">
                <label class="flex items-start gap-3">
                    <input type="checkbox" role="switch" class="switch" wire:model="is_active">
                    <span>Bisa dipilih di dokumen baru<span class="block text-sm text-muted">Matikan bila barang tidak dipakai lagi. Catatan lama tetap ada.</span></span>
                </label>
            </div>
        @endif

        <x-form-actions label="Simpan barang" :cancel="$item ? route('catalog.show', $item) : route('catalog.index')" />
    </form>
</div>
