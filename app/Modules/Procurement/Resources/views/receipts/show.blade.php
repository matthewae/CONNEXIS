@php
    use App\Core\Support\IndonesianNumber;
@endphp

<div>
    <x-page-head
        :title="$receipt->number"
        :back="$canOpenOrder ? route('procurement.orders.show', [$project, $receipt->order]) : route('inventory.stock.index', $project)"
        :back-label="$canOpenOrder ? $receipt->order->number : 'Gudang dan stok'"
    >
        @if ($canFinalize)
            <x-slot:actions>
                <a href="{{ route('procurement.receipts.edit', [$project, $receipt]) }}" class="btn">Ubah</a>
                <button type="button" class="btn btn-main" wire:click="finalize" wire:loading.attr="disabled" wire:target="finalize" @disabled($lacksReceipt)>Masukkan ke stok</button>
            </x-slot:actions>
        @endif
    </x-page-head>

    @if ($canFinalize && $lacksReceipt)
        <p class="mb-5 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink"><span class="flag" style="font-weight: 600">Foto bon atau nota belum ada.</span> Lampirkan dulu, lalu barangnya bisa dimasukkan ke stok.</p>
    @endif

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Vendor' => $receipt->order->vendor->name,
            'Tanggal terima' => $receipt->received_on->translatedFormat('j M Y'),
            'Gudang' => $warehouse,
            'Surat jalan' => $receipt->delivery_note_number,
            'Dicatat oleh' => $receipt->author->name,
        ] as $label => $value)
            @if ($value)
                <div class="min-w-0 desk:max-w-[280px]">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$receipt->status->tone()">{{ $receipt->status->label() }}</x-tag></dd>
        </div>
        @if ($receipt->notes)
            <div class="col-span-2 desk:basis-full">
                <dt class="text-sm text-muted">Catatan</dt>
                <dd class="max-w-[80ch] break-words whitespace-pre-line">{{ $receipt->notes }}</dd>
            </div>
        @endif
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid gap-5">
            <x-panel title="Barang">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th class="text-right!">Diterima baik</th>
                            <th class="text-right!">Ditolak</th>
                            @if ($canSeePrices)
                                <th class="text-right!">Nilai barang</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            @php($unit = $line->orderItem->unit->symbol)
                            <tr wire:key="line-{{ $line->id }}">
                                <td>
                                    <span style="font-weight: 600">{{ $line->item->name }}</span>
                                    <span class="block text-sm text-muted">{{ $line->item->code }}</span>
                                    @if ($line->rejection_reason)
                                        <span class="block text-sm break-words">Ditolak: {{ $line->rejection_reason }}</span>
                                    @endif
                                </td>
                                <td data-label="Diterima baik" class="desk:text-right"><span>{{ IndonesianNumber::format($line->quantity) }} {{ $unit }}@if ($line->orderItem->unit_id !== $line->item->unit_id)<span class="block text-sm text-muted">= {{ IndonesianNumber::format($line->base_quantity) }} {{ $line->item->unit->symbol }}</span>@endif</span></td>
                                <td data-label="Ditolak" class="desk:text-right {{ (float) $line->rejected_quantity > 0 ? 'text-bad' : 'text-muted' }}">{{ IndonesianNumber::format($line->rejected_quantity) }} {{ $unit }}</td>
                                @if ($canSeePrices)
                                    <td data-label="Nilai barang" class="desk:text-right">{{ $line->total_cost === null ? '' : IndonesianNumber::rupiah($line->total_cost) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-panel>

            @if ($canDiscard)
                <p><button type="button" class="link" x-data x-on:click="$dispatch('confirm', { title: 'Batalkan penerimaan ini?', message: 'Barangnya belum masuk stok, jadi tidak ada yang berubah di gudang.', action: 'Batalkan', run: () => $wire.discard() })">Batalkan penerimaan ini</button></p>
            @elseif ($canCancel)
                <p><button type="button" class="link" x-data x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan {{ $isDirect ? 'pembelian' : 'penerimaan' }} ini</button></p>
            @endif
        </div>

        <livewire:documents::attachment-panel :subject="$receipt" />
    </div>

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan {{ $isDirect ? 'pembelian' : 'penerimaan' }} ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">{{ $isDirect ? 'Pembelian tunai dan penerimaannya dibatalkan bersama.' : 'PO kembali menunggu barang ini.' }} Stok dikurangi dengan catatan baru bertanggal hari ini. Tidak bisa dibatalkan bila barangnya sudah dipakai.{{ $hasUnits ? ' Alat yang masuk daftar alat ikut batal, selama belum dipindahkan atau dipakai.' : '' }}</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Salah hitung jumlah yang datang" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan {{ $isDirect ? 'pembelian' : 'penerimaan' }}</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
