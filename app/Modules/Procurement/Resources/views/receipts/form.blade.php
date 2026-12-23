@php
    use App\Core\Support\IndonesianNumber;

    $cancel = $receipt ? route('procurement.receipts.show', [$project, $receipt]) : route('procurement.orders.show', [$project, $order]);
@endphp

<div class="max-w-[960px]">
    <x-page-head title="Terima barang" :back="$cancel" :back-label="$receipt?->number ?? $order->number">
        <x-slot:intro>Dari {{ $order->vendor->name }}, {{ $order->number }}. Jumlahnya sudah diisi sesuai yang belum datang. Ubah bila yang datang berbeda, dan isi 0 untuk barang yang belum datang.</x-slot:intro>
    </x-page-head>

    <form novalidate wire:submit="save(true)" class="grid gap-5" x-data="{ busy: false }" x-on:file-busy="busy = $event.detail">
        <x-panel title="Barang yang datang">
            @error('lines')
                <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560">{{ $message }}</p>
            @enderror
            <ol class="rows">
                @foreach ($expected as $line)
                    @php($unit = $line->unit->symbol)
                    <li wire:key="line-{{ $line->id }}" x-data class="grid gap-3 py-4! desk:grid-cols-[minmax(0,1fr)_170px_170px]">
                        <div class="min-w-0">
                            <p class="break-words" style="font-weight: 640">{{ $line->item->name }}</p>
                            <p class="text-sm text-muted">{{ $line->item->code }}</p>
                            <p class="text-sm text-muted">Belum datang {{ IndonesianNumber::format($line->inPurchaseUnit($line->outstandingBase())) }} dari {{ IndonesianNumber::format($line->quantity) }} {{ $unit }}</p>
                        </div>
                        <div class="grid grid-cols-2 gap-3 desk:contents">
                            <x-input :label="'Diterima baik ('.$unit.')'" :name="'lines.'.$line->id.'.quantity'" :wire:model="'lines.'.$line->id.'.quantity'" inputmode="decimal" autocomplete="off" />
                            <x-input :label="'Ditolak ('.$unit.')'" :name="'lines.'.$line->id.'.rejected_quantity'" :wire:model="'lines.'.$line->id.'.rejected_quantity'" inputmode="decimal" autocomplete="off" />
                        </div>
                        <div x-show="! ['', '0'].includes(String($wire.lines[{{ $line->id }}]?.rejected_quantity ?? '').trim())" x-cloak class="desk:col-span-3">
                            <x-input label="Kenapa ditolak" :name="'lines.'.$line->id.'.rejection_reason'" :wire:model="'lines.'.$line->id.'.rejection_reason'" maxlength="300" placeholder="Karung sobek dan semennya mengeras" />
                        </div>
                    </li>
                @endforeach
            </ol>
        </x-panel>

        <x-panel title="Gudang dan bukti">
            <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                @if ($warehouses === [])
                    <p class="text-muted desk:col-span-2">Proyek ini belum punya gudang. Gudang proyek dibuat dengan sendirinya saat barang pertama masuk.</p>
                @else
                    <x-select label="Masuk ke gudang" name="warehouse_id" wire:model="warehouse_id">
                        @foreach ($warehouses as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-select>
                @endif
                <x-date-input label="Tanggal terima" name="received_on" wire:model="received_on" />
                <x-input label="Nomor surat jalan" name="delivery_note_number" wire:model="delivery_note_number" maxlength="100" optional />
                <x-input label="Catatan" name="notes" wire:model="notes" maxlength="500" optional />
                <x-file-input
                    label="Foto bon atau nota"
                    name="file"
                    :$accept
                    :$maxBytes
                    :hint="match (true) {
                        $hasReceipt => 'Bonnya sudah ada. Unggah lagi hanya bila ada bon lain.',
                        $needsReceipt => 'Wajib ada sebelum barang masuk stok. Tanpa bon, simpan dulu dan finalkan nanti.',
                        default => 'Boleh kosong.',
                    }"
                    field-class="desk:col-span-2"
                />
            </div>
            <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">Surat jalan, faktur pajak, dan foto barang bisa dilampirkan setelah disimpan.</p>
        </x-panel>

        <div class="flex flex-wrap items-center justify-end gap-2 max-desk:*:flex-1">
            <a href="{{ $cancel }}" class="btn">Batal</a>
            <button type="button" class="btn" wire:click="save(false)" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save">Simpan dulu</button>
            <button type="submit" class="btn btn-main" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save">Simpan dan masukkan stok</button>
        </div>
    </form>
</div>
