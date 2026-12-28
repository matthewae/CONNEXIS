@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Procurement\RequisitionItemStatus;
@endphp

<div>
    <x-page-head :title="$requisition->purpose" :back="route('procurement.requisitions.index', $project)" back-label="Permintaan barang">
        <x-slot:actions>
            @if ($canChange)
                <a href="{{ route('procurement.requisitions.edit', [$project, $requisition]) }}" class="btn">Ubah</a>
                <button type="button" class="btn btn-main" wire:click="submitForApproval" wire:loading.attr="disabled" wire:target="submitForApproval">Ajukan persetujuan</button>
            @endif
            @if ($canOrder)
                <a href="{{ route('procurement.orders.create', [$project, 'permintaan' => $requisition->id]) }}" class="btn btn-main"><x-icon name="cart" /> Buat PO</a>
            @endif
        </x-slot:actions>
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Nomor' => $requisition->number,
            'Dibutuhkan' => $requisition->needed_on->translatedFormat('j M Y'),
            'Diminta oleh' => $requisition->requester->name,
            'Dibuat' => $requisition->created_at->translatedFormat('j M Y'),
        ] as $label => $value)
            <div class="min-w-0">
                <dt class="text-sm text-muted">{{ $label }}</dt>
                <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
            </div>
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$requisition->status->tone()">{{ $requisition->status->label() }}</x-tag></dd>
        </div>
        @if ($requisition->notes)
            <div class="col-span-2 desk:basis-full">
                <dt class="text-sm text-muted">Catatan</dt>
                <dd class="max-w-[80ch] break-words whitespace-pre-line">{{ $requisition->notes }}</dd>
            </div>
        @endif
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid gap-5">
            <x-panel title="Barang">
                @if ($canAdjust)
                    <x-slot:aside><button type="button" class="btn btn-small" x-on:click="$dispatch('open-dialog', { name: 'adjust' })">Sesuaikan jumlah</button></x-slot:aside>
                @endif
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th class="text-right!">Diminta</th>
                            @if ($isDecided || $canAdjust)
                                <th class="text-right!">Disetujui</th>
                            @endif
                            @if ($isDecided)
                                <th class="text-right!">Dipesan</th>
                                <th class="text-right!">Diterima</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            @php
                                $state = $progress[$line->id];
                                $isReduced = $line->approved_quantity !== null && $line->approved_quantity !== $line->quantity;
                            @endphp
                            <tr wire:key="line-{{ $line->id }}">
                                <td>
                                    <span style="font-weight: 600">{{ $line->item->name }}</span>
                                    <span class="block text-sm text-muted">{{ $line->item->code }}, {{ $line->item->category->name }}</span>
                                    @if ($line->notes)
                                        <span class="block text-sm break-words">{{ $line->notes }}</span>
                                    @endif
                                    @if ($line->status === RequisitionItemStatus::Closed)
                                        <x-tag class="mt-1">{{ $line->approvedBase()->isZero() ? 'Tidak disetujui' : 'Sisa ditutup' }}</x-tag>
                                    @elseif ($canClose && $line->status === RequisitionItemStatus::Open && ! $state->isOnItsWay())
                                        <button type="button" class="link mt-1 text-sm" wire:click="askToClose({{ $line->id }})">Tidak jadi dibeli</button>
                                    @endif
                                </td>
                                <td data-label="Diminta" class="desk:text-right">{{ IndonesianNumber::format($line->quantity) }} {{ $line->unit->symbol }}</td>
                                @if ($isDecided || $canAdjust)
                                    <td data-label="Disetujui" class="desk:text-right" @if ($isReduced) style="font-weight: 640" @endif>{{ IndonesianNumber::format($line->approved_quantity ?? '0') }} {{ $line->unit->symbol }}</td>
                                @endif
                                @if ($isDecided)
                                    <td data-label="Dipesan" class="desk:text-right">{{ $line->inRequestedUnit($state->ordered) }}</td>
                                    <td data-label="Diterima" class="desk:text-right {{ $state->isFulfilled() ? 'text-good' : '' }}">{{ $line->inRequestedUnit($state->received) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-panel>

            @if ($orders?->isNotEmpty())
                <x-panel title="Pembelian untuk permintaan ini">
                    <ul class="rows">
                        @foreach ($orders as $order)
                            <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1.5">
                                <div class="min-w-0">
                                    <a href="{{ route('procurement.orders.show', [$project, $order]) }}" class="link">{{ $order->number }}</a>
                                    <p class="text-sm break-words text-muted">{{ $order->vendor->name }}, {{ $order->ordered_on->translatedFormat('j M Y') }}</p>
                                </div>
                                <x-tag :tone="$order->status->tone()">{{ $order->status->label() }}</x-tag>
                            </li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif

            @if ($fulfilments->isNotEmpty())
                <x-panel title="Dipenuhi tanpa pembelian">
                    <ul class="rows">
                        @foreach ($fulfilments as $group)
                            @php($source = $group->first()->source)
                            <li class="min-w-0">
                                @if ($source?->canBeOpenedBy(auth()->user()))
                                    <a href="{{ $source->fulfilmentUrl() }}" class="link">{{ $source->fulfilmentLabel() }}</a>
                                @else
                                    <span style="font-weight: 600">{{ $source?->fulfilmentLabel() }}</span>
                                @endif
                                @foreach ($group as $fulfilment)
                                    @php($line = $lines->find($fulfilment->requisition_item_id))
                                    <p class="text-sm break-words text-muted">{{ $line->item->name }}: {{ IndonesianNumber::format($fulfilment->fulfilled_quantity) }} dari {{ IndonesianNumber::format($fulfilment->planned_quantity) }} {{ $line->item->unit->symbol }} sudah datang</p>
                                @endforeach
                            </li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif

            @if ($canCancel)
                <p><button type="button" class="link" x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan permintaan ini</button></p>
            @endif
        </div>

        <div class="grid gap-5">
            <livewire:approvals::approval-panel :subject="$requisition" />
            <livewire:documents::attachment-panel :subject="$requisition" />
        </div>
    </div>

    @if ($canAdjust)
        <x-dialog name="adjust" title="Sesuaikan jumlah yang boleh dibeli">
            <form novalidate wire:submit="adjust">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Isi 0 untuk barang yang tidak disetujui. Setelah disimpan, permintaan masih perlu Anda setujui.</p>
                    @foreach ($lines as $line)
                        <x-input
                            :label="$line->item->name.', diminta '.IndonesianNumber::format($line->quantity).' '.$line->unit->symbol"
                            :name="'approved.'.$line->id"
                            wire:model="approved.{{ $line->id }}"
                            inputmode="decimal"
                        />
                    @endforeach
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="adjust">Simpan jumlah</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canClose)
        <x-dialog name="close-line" title="Tutup sisa barang ini?">
            <form novalidate wire:submit="closeLine">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">{{ $lines->firstWhere('id', $closing)?->item->name }} tidak akan ditawarkan lagi saat membuat PO.</p>
                    <x-input label="Alasan" name="close_reason" wire:model="close_reason" maxlength="300" placeholder="Memakai sisa proyek lain" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="closeLine">Tutup barang</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan permintaan ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Permintaan tetap tersimpan dan bisa dibaca, tetapi tidak bisa dipakai lagi.</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Pekerjaan ditunda" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan permintaan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
