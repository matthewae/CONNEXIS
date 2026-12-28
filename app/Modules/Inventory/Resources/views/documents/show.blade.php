@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Inventory\StockDocumentStatus;
@endphp

<div>
    <x-page-head :title="$document->number" :back="route('inventory.documents.index', $project)" back-label="Transaksi stok">
        @if ($canTakeBack)
            <x-slot:actions><button type="button" class="btn" x-data x-on:click="$dispatch('open-dialog', { name: 'return' })">Catat barang kembali</button></x-slot:actions>
        @endif
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Jenis' => $document->type->label(),
            'Tanggal' => $document->occurred_on->translatedFormat('j M Y'),
            ($document->destination ? 'Dari gudang' : 'Gudang') => $document->warehouse->label(),
            'Ke gudang' => $document->destination?->label(),
            'Dipakai untuk' => $document->work_area,
            'Diambil oleh' => $document->received_by,
            'Keterangan' => $document->reason,
            'Dicatat oleh' => $document->author->name,
        ] as $label => $value)
            @if ($value)
                <div class="min-w-0 desk:max-w-[280px]">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
        @if ($document->issue)
            <div>
                <dt class="text-sm text-muted">Barang keluarnya</dt>
                <dd><a href="{{ route('inventory.documents.show', [$project, $document->issue]) }}" class="link">{{ $document->issue->number }}</a></dd>
            </div>
        @endif
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$document->status->tone()">{{ $document->status->label() }}</x-tag></dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid gap-5">
            <x-panel title="Barang">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            @if ($isCount)
                                <th class="text-right!">Tercatat</th>
                                <th class="text-right!">Di gudang</th>
                                <th class="text-right!">Selisih</th>
                            @else
                                <th class="text-right!">Jumlah</th>
                            @endif
                            @if ($isIssue)
                                <th class="text-right!">Kembali</th>
                            @endif
                            @if ($values !== [])
                                <th class="text-right!">Nilai</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($document->items as $line)
                            @php($base = $line->item->unit->symbol)
                            <tr wire:key="line-{{ $line->id }}">
                                <td>
                                    <span style="font-weight: 600">{{ $line->item->name }}</span>
                                    <span class="block text-sm text-muted">{{ $line->item->code }}</span>
                                    @if ($line->notes)
                                        <span class="block text-sm break-words">{{ $line->notes }}</span>
                                    @endif
                                </td>
                                @if ($isCount)
                                    <td data-label="Tercatat" class="desk:text-right">{{ IndonesianNumber::format($line->expected_quantity ?? '0') }} {{ $base }}</td>
                                @endif
                                <td data-label="{{ $isCount ? 'Di gudang' : 'Jumlah' }}" class="desk:text-right"><span>{{ IndonesianNumber::format($line->quantity) }} {{ $line->unit->symbol }}@if ($line->unit_id !== $line->item->unit_id)<span class="block text-sm text-muted">= {{ IndonesianNumber::format($line->base_quantity) }} {{ $base }}</span>@endif</span></td>
                                @if ($isCount)
                                    @php($difference = $line->difference())
                                    <td data-label="Selisih" class="desk:text-right {{ $difference->isNegative() ? 'text-bad' : '' }}" style="font-weight: 640">{{ $difference->isZero() ? 'Cocok' : ($difference->isPositive() ? '+' : '').IndonesianNumber::format($difference)." {$base}" }}</td>
                                @endif
                                @if ($isIssue)
                                    <td data-label="Kembali" class="desk:text-right">{{ IndonesianNumber::format(Brick\Math\BigDecimal::of($line->base_quantity)->minus($remaining[$line->id])) }} {{ $base }}</td>
                                @endif
                                @if ($values !== [])
                                    <td data-label="Nilai" class="desk:text-right">{{ isset($values[$line->item_id]) ? IndonesianNumber::rupiah($values[$line->item_id]) : '' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-panel>

            @if ($document->returns->isNotEmpty())
                <x-panel title="Barang yang kembali">
                    <div class="rows">
                        @foreach ($document->returns as $return)
                            <div class="flex items-center justify-between gap-3">
                                <span><a href="{{ route('inventory.documents.show', [$project, $return]) }}" class="link">{{ $return->number }}</a><span class="block text-sm text-muted">{{ $return->occurred_on->translatedFormat('j M Y') }}</span></span>
                                <x-tag :tone="$return->status->tone()">{{ $return->status->label() }}</x-tag>
                            </div>
                        @endforeach
                    </div>
                </x-panel>
            @endif

            @if ($canCancel)
                <p><button type="button" class="link" x-data x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan transaksi ini</button></p>
            @endif
        </div>

        <div class="grid gap-5">
            @if ($isCount)
                <livewire:approvals::approval-panel :subject="$document" />
            @endif
            <livewire:documents::attachment-panel :subject="$document" />
        </div>
    </div>

    @if ($canTakeBack)
        <x-dialog name="return" title="Catat barang kembali">
            <form novalidate wire:submit="takeBack">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Barang kembali ke {{ $document->warehouse->label() }}, dan biaya proyek berkurang sebesar nilainya.</p>
                    @foreach ($document->items as $line)
                        @if ($remaining[$line->id]->isPositive())
                            <x-input
                                :label="$line->item->name.' ('.$line->unit->symbol.')'"
                                :name="'returned.'.$line->id"
                                :wire:model="'returned.'.$line->id"
                                :hint="'Paling banyak '.IndonesianNumber::format($remaining[$line->id]->dividedBy($line->unit_factor, 4, Brick\Math\RoundingMode::Down)).' '.$line->unit->symbol"
                                inputmode="decimal"
                                autocomplete="off"
                            />
                        @endif
                    @endforeach
                    <x-date-input label="Tanggal kembali" name="returned_on" wire:model="returned_on" />
                    <x-input label="Keterangan" name="return_reason" wire:model="return_reason" maxlength="200" optional />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="takeBack">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan transaksi ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Stok dan biaya dikembalikan dengan catatan baru bertanggal hari ini. Transaksi yang salah tetap terlihat di Buku Material sebagai riwayat. Bila Anda mencatat ulang yang benar, pakai tanggal hari ini juga, supaya rekap periode yang lama tidak menghitungnya dua kali.</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Salah pilih barang" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan transaksi</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
