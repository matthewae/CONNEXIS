<div>
    <x-page-head :title="$item->name" :back="route('catalog.index')" back-label="Katalog barang">
        @if ($canManage)
            <x-slot:actions><a href="{{ route('catalog.edit', $item) }}" class="btn">Ubah barang</a></x-slot:actions>
        @endif
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Kode' => $item->code,
            'Kategori' => $item->category->name,
            'Jenis' => $item->category->kind->label(),
            'Satuan dasar' => $item->unit->symbol,
            'Satuan beli' => $conversions->map(fn ($conversion) => "1 {$conversion->unit->symbol} = ".App\Core\Support\IndonesianNumber::format($conversion->factor)." {$item->unit->symbol}")->join(', '),
            'Cara mencatat' => $item->tracking->label(),
            'Spesifikasi' => $item->specification,
        ] as $label => $value)
            @if ($value)
                <div class="min-w-0">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
        @unless ($item->is_active)
            <div><dt class="mb-0.5 text-sm text-muted">Status</dt><dd><x-tag>Nonaktif</x-tag></dd></div>
        @endunless
    </dl>

    @if ($canSeePrices)
        <x-panel title="Harga acuan internal">
            <x-slot:aside><span class="flex items-center gap-1.5 text-sm text-muted"><x-icon name="lock" class="size-4" /> Tidak pernah tampil di laporan eksternal</span></x-slot:aside>

            @if ($canManagePrices)
                <form novalidate wire:submit="savePrice" class="grid items-start gap-3 border-b border-line-soft bg-petrol-50 px-[18px] py-3.5 desk:grid-cols-2 wide:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1.2fr)_minmax(0,1fr)_auto]">
                    <x-input label="Harga per {{ $item->unit->symbol }}" name="price" wire:model="price" inputmode="decimal" placeholder="75.000" />
                    <x-select label="Vendor" name="vendor_id" wire:model="vendor_id">
                        <option value="">Harga umum</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                        @endforeach
                    </x-select>
                    <x-select label="Proyek" name="project_id" wire:model="project_id">
                        <option value="">Semua proyek</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->name }}</option>
                        @endforeach
                    </x-select>
                    <x-date-input label="Mulai berlaku" name="effective_from" wire:model="effective_from" />
                    <button type="submit" class="btn btn-main wide:mt-[25px]" wire:loading.attr="disabled" wire:target="savePrice">Simpan harga</button>
                </form>
            @endif

            @if ($prices->isEmpty())
                <x-empty title="Belum ada harga">Harga acuan dipakai sebagai isian awal saat membuat PO dan bisa berbeda per vendor.</x-empty>
            @else
                <table class="data-table">
                    <thead><tr><th>Harga per {{ $item->unit->symbol }}</th><th>Vendor</th><th>Proyek</th><th>Mulai berlaku</th><th>Status</th>@if ($canManagePrices)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
                    <tbody>
                        @foreach ($prices as $row)
                            <tr wire:key="price-{{ $row->id }}">
                                <td style="font-weight: 640">{{ App\Core\Support\IndonesianNumber::rupiah($row->price) }}</td>
                                <td data-label="Vendor">{{ $row->vendor?->name ?? 'Harga umum' }}</td>
                                <td data-label="Proyek">{{ $row->project?->name ?? 'Semua proyek' }}</td>
                                <td data-label="Mulai berlaku">{{ $row->effective_from->translatedFormat('j M Y') }}</td>
                                <td data-label="Status">
                                    @if ($row->isScheduled())
                                        <x-tag tone="wait">Dijadwalkan</x-tag>
                                    @elseif (in_array($row->id, $currentIds, true))
                                        <x-tag tone="good">Berlaku</x-tag>
                                    @else
                                        <x-tag>Sudah diganti</x-tag>
                                    @endif
                                </td>
                                @if ($canManagePrices)
                                    <td class="row-actions desk:text-right">
                                        @if ($row->isScheduled())
                                            <button type="button" class="btn btn-small max-desk:w-full" x-on:click="$dispatch('confirm', {
                                                title: 'Batalkan harga ini?',
                                                message: 'Harga ini belum mulai berlaku, jadi aman dibatalkan.',
                                                action: 'Batalkan harga',
                                                run: () => $wire.cancelPrice({{ $row->id }}),
                                            })">Batalkan</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-panel>
    @endif
</div>
