@php
    use App\Core\Support\IndonesianNumber;
@endphp

<div class="max-w-[960px]">
    <x-page-head title="Tarif internal alat" :back="route('equipment.units.index')" back-label="Daftar alat">
        <x-slot:intro>Biaya yang dibebankan ke proyek setiap kali alat milik sendiri dipakai. Harga untuk klien diatur terpisah, di katalog dan margin.</x-slot:intro>
    </x-page-head>

    @if ($items->isEmpty())
        <x-panel>
            <x-empty title="Belum ada alat milik sendiri">
                Tarif bisa diisi setelah alatnya masuk daftar alat.
                <x-slot:actions><a href="{{ route('equipment.units.index') }}" class="btn">Buka daftar alat</a></x-slot:actions>
            </x-empty>
        </x-panel>
    @endif

    <div class="grid gap-5">
        @foreach ($items as $item)
            @php($history = $rates->get($item->id, collect()))
            <x-panel :title="$item->name" wire:key="item-{{ $item->id }}">
                @if ($canSet)
                    <x-slot:aside><button type="button" class="btn btn-small" wire:click="edit({{ $item->id }})">{{ $history->isEmpty() ? 'Isi tarif' : 'Ubah tarif' }}</button></x-slot:aside>
                @endif
                <p class="px-[18px] pt-3 text-sm text-muted">{{ $item->category->name }}, {{ $owned->get($item->id, 0) }} unit milik sendiri</p>
                @if ($waiting->get($item->id, 0) > 0)
                    <p class="px-[18px] pt-1 text-sm"><span class="flag">{{ $waiting->get($item->id) }} hari pakai belum punya biaya.</span> {{ $history->isEmpty() ? 'Isi tarif yang berlaku sejak hari pertama dipakai.' : 'Periksa tanggal mulai tarifnya, atau jam pakainya bila tarifnya per jam.' }}</p>
                @endif
                @if ($history->isEmpty())
                    <p class="px-[18px] py-3.5">Belum ada tarif.</p>
                @else
                    <table class="data-table mt-2">
                        <thead><tr><th>Berlaku mulai</th><th>Untuk</th><th class="text-right!">Tarif</th>@if ($canSet)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($history as $entry)
                                <tr wire:key="rate-{{ $entry->id }}">
                                    <td>{{ $entry->effective_from->translatedFormat('j M Y') }} @if ($entry->isScheduled())<x-tag class="ml-1.5">Akan datang</x-tag>@endif</td>
                                    <td data-label="Untuk"><span class="min-w-0 break-words">{{ $entry->project?->name ?? 'Semua proyek' }}</span></td>
                                    <td data-label="Tarif" class="desk:text-right">{{ IndonesianNumber::rupiah($entry->rate) }} per {{ $entry->rate_basis->noun() }}</td>
                                    @if ($canSet)
                                        <td class="row-actions desk:text-right">
                                            @if ($entry->isScheduled())
                                                <button type="button" class="btn btn-small" x-data x-on:click="$dispatch('confirm', { title: 'Hapus rencana tarif ini?', message: 'Tarif ini belum berlaku, jadi belum dipakai menghitung apa pun.', action: 'Hapus', run: () => $wire.cancel({{ $entry->id }}) })">Hapus</button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-panel>
        @endforeach
    </div>

    @if ($canSet)
        <x-dialog name="rate" title="Tarif {{ $editingName }}">
            <form novalidate wire:submit="save">
                <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                    <x-input label="Tarif (Rp)" name="rate" inputmode="decimal" wire:model="rate" />
                    <x-select label="Dihitung" name="rate_basis" wire:model="rate_basis">
                        @foreach ($bases as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-date-input label="Berlaku mulai" name="effective_from" wire:model="effective_from" />
                    <x-select label="Untuk" name="project_id" wire:model="project_id">
                        <option value="">Semua proyek</option>
                        @foreach ($projects as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}</option>
                        @endforeach
                    </x-select>
                    <p class="text-sm text-muted desk:col-span-2">Hari yang biayanya sudah dihitung tidak berubah. Setengah hari dihitung setengah tarif harian.</p>
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
