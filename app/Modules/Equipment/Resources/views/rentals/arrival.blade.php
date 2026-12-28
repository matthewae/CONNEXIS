<div class="max-w-[820px]">
    <x-page-head title="Catat kedatangan alat sewa" :back="$back" :back-label="$rental->number">
        <x-slot:intro>Dari {{ $rental->vendor->name }}. Periksa kondisi setiap alat sebelum diterima, karena kerusakan setelah ini dianggap terjadi di proyek.</x-slot:intro>
    </x-page-head>

    @if ($rows === [])
        <x-panel>
            <x-empty title="Semua alat sudah datang">
                Tidak ada lagi yang ditunggu dari sewa ini.
                <x-slot:actions><a href="{{ $back }}" class="btn">Kembali</a></x-slot:actions>
            </x-empty>
        </x-panel>
    @else
        <form novalidate wire:submit="save" class="grid gap-5">
            <x-panel title="Alat yang datang">
                @error('rows')
                    <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560" role="alert">{{ $message }}</p>
                @enderror
                <ul class="rows">
                    @foreach ($rows as $key => $row)
                        @php($line = $lines[$row['line_id']])
                        <li wire:key="row-{{ $key }}" class="grid items-start gap-x-5 gap-y-2.5 desk:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                            <label class="flex min-w-0 items-start gap-3 py-1">
                                <input type="checkbox" class="check mt-0.5" wire:model="rows.{{ $key }}.arrived">
                                <span class="min-w-0">
                                    <span class="block break-words" style="font-weight: 640">{{ $line->item->name }}</span>
                                    @if ($line->notes)
                                        <span class="block text-sm break-words text-muted">{{ $line->notes }}</span>
                                    @endif
                                </span>
                            </label>
                            <div class="grid grid-cols-2 items-start gap-2" x-data x-show="$wire.rows[@js($key)]?.arrived">
                                <div>
                                    <label for="serial-{{ $key }}" class="mb-1 block text-sm text-muted" style="font-weight: 560">Nomor seri</label>
                                    <input id="serial-{{ $key }}" type="text" maxlength="100" autocomplete="off" class="control" wire:model="rows.{{ $key }}.serial_number" placeholder="Boleh kosong">
                                </div>
                                <div>
                                    <label for="condition-{{ $key }}" class="mb-1 block text-sm text-muted" style="font-weight: 560">Kondisi</label>
                                    <select id="condition-{{ $key }}" class="control" wire:model="rows.{{ $key }}.condition">
                                        @foreach ($conditions as $option)
                                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-panel>

            <x-panel title="Serah terima">
                <div class="grid items-start gap-4 p-[18px] desk:grid-cols-3">
                    <x-date-input label="Tanggal datang" name="moved_on" wire:model="moved_on" hint="Sewa dihitung mulai tanggal ini." />
                    <x-input label="Pengantar dari vendor" name="handed_by" wire:model="handed_by" maxlength="120" autocomplete="off" optional />
                    <x-input label="Penerima" name="received_by" wire:model="received_by" maxlength="120" autocomplete="off" />
                    <x-input label="Catatan" name="notes" wire:model="notes" maxlength="500" field-class="desk:col-span-3" optional />
                </div>
            </x-panel>

            <div class="flex justify-end gap-2 max-desk:*:flex-1">
                <a href="{{ $back }}" class="btn">Batal</a>
                <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
            </div>
        </form>
    @endif
</div>
