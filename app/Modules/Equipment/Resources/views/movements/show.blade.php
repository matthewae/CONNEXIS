@php
    use App\Modules\Equipment\Livewire\UnitIndex;
@endphp

<div>
    <x-page-head
        :title="$type->label()"
        :back="$project ? route('equipment.movements.index', $project) : route('equipment.units.index', ['lokasi' => UnitIndex::STORE])"
        :back-label="$project ? 'Serah terima alat' : 'Daftar alat'"
    >
        <x-slot:intro>{{ $movement->number }}</x-slot:intro>
        @unless ($movement->isCancelled())
            <x-slot:actions>
                <a href="{{ $movement->url($project, 'pdf') }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak {{ $type->isHandover() ? 'tanda terima' : 'berita acara' }}</a>
            </x-slot:actions>
        @endunless
    </x-page-head>

    @if ($movement->isCancelled())
        <p class="panel mb-5 px-[18px] py-3.5">
            <span style="font-weight: 640">Dibatalkan {{ $movement->canceller?->name }}, {{ $movement->cancelled_at->translatedFormat('j M Y') }}.</span>
            {{ $movement->cancel_reason }}
        </p>
    @endif

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Tanggal' => $movement->moved_on->translatedFormat('j M Y'),
            'Dari' => $type === App\Modules\Equipment\MovementType::Transfer ? $movement->fromProject?->name ?? 'Gudang perusahaan' : null,
            ($type === App\Modules\Equipment\MovementType::Transfer ? 'Ke' : 'Lokasi') => ($movement->toProject ?? ($type === App\Modules\Equipment\MovementType::Transfer ? null : $movement->fromProject))?->name ?? 'Gudang perusahaan',
            'Diserahkan' => $movement->handed_by,
            'Diterima' => $movement->received_by,
            'Kembali paling lambat' => $movement->due_on?->translatedFormat('j M Y'),
            'Dicatat oleh' => $movement->author->name,
        ] as $label => $value)
            @if ($value)
                <div class="min-w-0 desk:max-w-[280px]">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
        @if ($movement->notes)
            <div class="col-span-2 desk:basis-full">
                <dt class="text-sm text-muted">Keterangan</dt>
                <dd class="max-w-[80ch] break-words whitespace-pre-line">{{ $movement->notes }}</dd>
            </div>
        @endif
    </dl>

    <div @class(['grid items-start gap-5', 'wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]' => $hasAttachments])>
        <div class="grid gap-5">
            <x-panel title="Alat">
                <table class="data-table">
                    <thead><tr><th>Alat</th><th>Kondisi sebelumnya</th><th>Kondisi dicatat</th></tr></thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr wire:key="line-{{ $line->id }}">
                                <td>
                                    <a href="{{ route('equipment.units.show', $line->unit) }}" class="link">{{ $line->unit->item->name }}</a>
                                    <span class="block text-sm break-words text-muted">{{ collect([$line->unit->code, $line->unit->description, $line->unit->serial_number])->filter()->join(', ') }}</span>
                                    @if ($line->notes)
                                        <span class="block text-sm break-words">{{ $line->notes }}</span>
                                    @endif
                                </td>
                                <td data-label="Kondisi sebelumnya" class="text-muted">{{ $line->condition_before?->label() ?? 'Baru dicatat' }}</td>
                                <td data-label="Kondisi dicatat"><x-tag :tone="$line->condition_after->tone()">{{ $line->condition_after->label() }}</x-tag></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-panel>

            @if ($canCancel)
                <p><button type="button" class="link" x-data x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan catatan ini</button></p>
            @endif
        </div>

        @if ($hasAttachments)
            <livewire:documents::attachment-panel :subject="$movement" />
        @endif
    </div>

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan catatan ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Lokasi, status, pemakai, dan kondisi alat kembali seperti sebelum dicatat. Catatannya tetap tersimpan sebagai batal.</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Salah pilih alat" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan catatan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
