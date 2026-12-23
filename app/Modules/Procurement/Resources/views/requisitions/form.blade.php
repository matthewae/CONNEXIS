@php
    $cancel = $requisition ? route('procurement.requisitions.show', [$project, $requisition]) : route('procurement.requisitions.index', $project);
@endphp

<div class="max-w-[860px]">
    <x-page-head
        :title="$requisition ? 'Ubah permintaan barang' : 'Buat permintaan barang'"
        :back="$cancel"
        :back-label="$requisition?->number ?? 'Permintaan barang'"
    />

    <form novalidate wire:submit="save(true)" class="grid gap-5">
        <x-panel title="Kebutuhan">
            <div class="grid gap-4 p-[18px] desk:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <x-input label="Untuk pekerjaan apa" name="purpose" wire:model="purpose" maxlength="200" placeholder="Pengecoran kolom lantai 2" required />
                <x-date-input label="Dibutuhkan tanggal" name="needed_on" wire:model="needed_on" />
                <x-field label="Catatan" name="notes" optional class="desk:col-span-2">
                    <textarea id="notes" rows="2" maxlength="1000" wire:model="notes" class="control" aria-describedby="notes-note"></textarea>
                </x-field>
            </div>
        </x-panel>

        <x-panel title="Barang yang diminta" class="overflow-visible!">
            @error('lines')
                <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560">{{ $message }}</p>
            @enderror
            @if ($options === [])
                <x-empty title="Katalog barang masih kosong">Minta petugas pengadaan atau administrator mengisi katalog dulu.</x-empty>
            @else
                <x-line-items source="catalog" :$options :blank="['quantity' => '', 'notes' => '']" columns="desk:grid-cols-[130px_130px_minmax(0,1fr)]">
                    <x-line-field label="Jumlah" field="quantity" inputmode="decimal" note="inBaseUnit(line)" is-first />
                    <x-line-unit />
                    <x-line-field label="Merek, ukuran, atau catatan (boleh kosong)" field="notes" maxlength="300" field-class="col-span-2 desk:col-span-1" />
                </x-line-items>
            @endif
            <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">Barang belum ada di daftar? Minta petugas pengadaan menambahkannya ke katalog.</p>
        </x-panel>

        <div class="flex flex-wrap items-center justify-end gap-2 max-desk:*:flex-1">
            <a href="{{ $cancel }}" class="btn">Batal</a>
            <button type="button" class="btn" wire:click="save(false)" wire:loading.attr="disabled" wire:target="save">Simpan dulu</button>
            <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan dan ajukan</button>
        </div>
        <p class="text-right text-sm text-muted max-desk:text-left">Gambar atau foto bisa dilampirkan setelah permintaan disimpan.</p>
    </form>
</div>
