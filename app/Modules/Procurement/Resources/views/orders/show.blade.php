@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Procurement\Contracts\TaxMode;
@endphp

<div>
    <x-page-head :title="$order->number" :back="route('procurement.orders.index', $project)" back-label="Pembelian">
        <x-slot:actions>
            @if ($canPrint)
                <a href="{{ route('procurement.orders.pdf', [$project, $order]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak PO</a>
            @endif
            @if ($canChange)
                <a href="{{ route('procurement.orders.edit', [$project, $order]) }}" class="btn">Ubah</a>
                <button type="button" class="btn btn-main" wire:click="submitForApproval" wire:loading.attr="disabled" wire:target="submitForApproval">Ajukan persetujuan</button>
            @endif
            @if ($canReceive)
                <a href="{{ route('procurement.orders.receive', [$project, $order]) }}" class="btn btn-main"><x-icon name="warehouse" /> Terima barang</a>
            @endif
        </x-slot:actions>
    </x-page-head>

    @if ($canPrint && $isCompanyUnnamed)
        <p class="mb-5 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">Nama dan alamat perusahaan belum diisi, jadi belum tampil di PO. Administrator mengisinya di menu Pengaturan, bagian Perusahaan.</p>
    @endif

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Vendor' => $order->vendor->name,
            ($isOrder ? 'Tanggal PO' : 'Tanggal beli') => $order->ordered_on->translatedFormat('j M Y'),
            'Kirim paling lambat' => $order->delivery_on?->translatedFormat('j M Y'),
            'Dikirim ke' => $order->delivery_address,
            'Dibuat oleh' => $order->author->name,
        ] as $label => $value)
            @if ($value)
                <div class="min-w-0 desk:max-w-[280px]">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd @class(['break-words', 'flag' => $label === 'Kirim paling lambat' && $order->isLate()]) style="font-weight: 640">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$order->status->tone()">{{ $order->status->label() }}</x-tag></dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid gap-5">
            <x-panel title="Barang">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th class="text-right!">Jumlah</th>
                            @if ($order->status->isIssued())
                                <th class="text-right!">Diterima</th>
                            @endif
                            @if ($canSeePrices)
                                <th class="text-right!">Harga satuan</th>
                                <th class="text-right!">Jumlah harga</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr wire:key="line-{{ $line->id }}">
                                <td>
                                    <span style="font-weight: 600">{{ $line->item->name }}</span>
                                    <span class="block text-sm text-muted">{{ $line->item->code }}</span>
                                    @if ($line->requisitionItem)
                                        <a href="{{ route('procurement.requisitions.show', [$project, $line->requisitionItem->requisition]) }}" class="link text-sm">{{ $line->requisitionItem->requisition->number }}</a>
                                    @endif
                                    @if ($line->notes)
                                        <span class="block text-sm break-words">{{ $line->notes }}</span>
                                    @endif
                                </td>
                                <td data-label="Jumlah" class="desk:text-right">{{ IndonesianNumber::format($line->quantity) }} {{ $line->unit->symbol }}</td>
                                @if ($order->status->isIssued())
                                    <td data-label="Diterima" class="desk:text-right {{ $line->outstandingBase()->isZero() ? 'text-good' : '' }}">{{ IndonesianNumber::format($line->inPurchaseUnit($line->received_quantity)) }} {{ $line->unit->symbol }}</td>
                                @endif
                                @if ($canSeePrices)
                                    <td data-label="Harga satuan" class="desk:text-right"><span>{{ IndonesianNumber::rupiah($line->unit_price) }}@if ((float) $line->discount_rate > 0)<span class="block text-sm text-muted">potongan {{ IndonesianNumber::format($line->discount_rate) }}%</span>@endif</span></td>
                                    <td data-label="Jumlah harga" class="desk:text-right">{{ IndonesianNumber::rupiah($line->line_total) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($canSeePrices)
                    <dl class="ml-auto grid gap-1.5 border-t border-line-soft px-[18px] py-3.5 desk:max-w-[380px] desk:border-t-0">
                        <div class="flex justify-between gap-4"><dt class="text-muted">Harga barang</dt><dd>{{ IndonesianNumber::rupiah($order->subtotal) }}</dd></div>
                        @if ((float) $order->discount_total > 0)
                            <div class="flex justify-between gap-4"><dt class="text-muted">Potongan</dt><dd>-{{ IndonesianNumber::rupiah($order->discount_total) }}</dd></div>
                        @endif
                        @if ($order->tax_mode !== TaxMode::None)
                            <div class="flex justify-between gap-4"><dt class="text-muted">{{ $order->tax_mode === TaxMode::Inclusive ? 'Sudah termasuk PPN' : 'PPN' }} {{ IndonesianNumber::format($order->tax_rate) }}%{{ $order->tax_portion === '1/1' ? '' : " x {$order->tax_portion}" }}</dt><dd>{{ IndonesianNumber::rupiah($order->tax_total) }}</dd></div>
                        @endif
                        <div class="flex items-baseline justify-between gap-4 border-t border-line pt-2"><dt style="font-weight: 640">Jumlah akhir</dt><dd class="text-lg" style="font-weight: 680">{{ IndonesianNumber::rupiah($order->grand_total) }}</dd></div>
                    </dl>
                @endif
            </x-panel>

            @if ($order->terms)
                <x-panel title="Syarat untuk vendor"><p class="px-[18px] py-4 break-words whitespace-pre-line">{{ $order->terms }}</p></x-panel>
            @endif

            @if ($canCancel)
                <p><button type="button" class="link" x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan PO ini</button></p>
            @elseif ($canClose)
                <p><button type="button" class="link" x-on:click="$dispatch('open-dialog', { name: 'close' })">Tutup PO, sisanya tidak dikirim</button></p>
            @endif
        </div>

        <div class="grid gap-5">
            @if ($receipts->isNotEmpty())
                <x-panel title="Penerimaan barang">
                    <div class="rows">
                        @foreach ($receipts as $receipt)
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                <span><a href="{{ route('procurement.receipts.show', [$project, $receipt]) }}" class="link">{{ $receipt->number }}</a><span class="block text-sm text-muted">{{ $receipt->received_on->translatedFormat('j M Y') }}</span></span>
                                <x-tag :tone="$receipt->status->tone()">{{ $receipt->status->label() }}</x-tag>
                            </div>
                        @endforeach
                    </div>
                </x-panel>
            @endif
            @if ($isOrder)
                <livewire:approvals::approval-panel :subject="$order" />
            @endif
            <livewire:documents::attachment-panel :subject="$order" />
        </div>
    </div>

    @if ($canClose)
        <x-dialog name="close" title="Tutup PO ini?">
            <form novalidate wire:submit="close">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Barang yang belum datang dianggap tidak dikirim, dan bisa dipesan lagi di PO lain.</p>
                    <x-input label="Alasan" name="close_reason" wire:model="close_reason" maxlength="300" placeholder="Stok vendor habis" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="close">Tutup PO</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan PO ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">PO tetap tersimpan dan bisa dibaca. Barangnya bisa dipesan lagi di PO lain. Beri tahu vendor bila PO sudah dikirim.</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Pindah ke vendor lain" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan PO</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
