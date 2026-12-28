@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Equipment\MovementType;

    $formUrl = fn (MovementType $type) => $unit->project === null
        ? route('equipment.store.movements.create', [$type->slug(), 'alat' => $unit->id])
        : route('equipment.movements.create', [$unit->project, $type->slug(), 'alat' => $unit->id]);
    [$main, $more] = [array_slice($movements, 0, 2), array_slice($movements, 2)];
@endphp

<div>
    <x-page-head :title="$unit->item->name" :back="route('equipment.units.index')" back-label="Daftar alat">
        <x-slot:intro>{{ collect([$unit->code, $unit->description])->filter()->join(', ') }}</x-slot:intro>
        <x-slot:actions>
            @if ($canEdit)
                <button type="button" class="btn" x-on:click="$dispatch('open-dialog', { name: 'edit' })">Ubah data</button>
            @endif
            @foreach ($main as $type)
                <a href="{{ $formUrl($type) }}" @class(['btn', 'btn-main' => $loop->first])>{{ $type->action() }}</a>
            @endforeach
        </x-slot:actions>
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-equipment::unit-status :$unit /></dd>
        </div>
        <div>
            <dt class="mb-0.5 text-sm text-muted">Kondisi</dt>
            <dd><x-tag :tone="$unit->condition->tone()">{{ $unit->condition->label() }}</x-tag></dd>
        </div>
        <div class="min-w-0 desk:max-w-[280px]">
            <dt class="text-sm text-muted">Lokasi</dt>
            <dd class="break-words" style="font-weight: 640">
                @if (! $unit->status->isActive())
                    Sudah keluar
                @elseif ($unit->project === null)
                    Gudang perusahaan
                @else
                    <a href="{{ route('equipment.site.index', $unit->project) }}" class="link">{{ $unit->project->name }}</a>
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-sm text-muted">Kepemilikan</dt>
            <dd style="font-weight: 640">
                {{ $unit->ownership->label() }}
                @if ($rental)
                    <a href="{{ route('equipment.rentals.show', [$rental->project, $rental]) }}" class="link block text-sm">{{ $rental->number }}</a>
                @endif
            </dd>
        </div>
        @foreach ([
            'Nomor seri' => $unit->serial_number,
            'Ada sejak' => $unit->acquired_on?->translatedFormat('j M Y'),
            'Pernah dipakai' => $usageCount === 0 ? null : IndonesianNumber::format((string) $daysUsed, 1).' hari'.($hoursUsed > 0 ? ', '.IndonesianNumber::format((string) $hoursUsed, 2).' jam' : ''),
        ] as $label => $value)
            @if ($value)
                <div class="min-w-0">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
        @if ($canSeeCost)
            <div>
                <dt class="text-sm text-muted">Harga perolehan</dt>
                <dd style="font-weight: 640">
                    {{ $unit->acquisition_cost === null ? 'Belum diisi' : IndonesianNumber::rupiah($unit->acquisition_cost) }}
                    @if ($canSetCost)
                        <button type="button" class="link block text-sm" x-on:click="$wire.acquisition_cost = @js($unit->acquisition_cost === null ? '' : IndonesianNumber::format($unit->acquisition_cost)); $dispatch('open-dialog', { name: 'cost' })">{{ $unit->acquisition_cost === null ? 'Isi' : 'Ubah' }}</button>
                    @endif
                </dd>
            </div>
        @endif
        @if ($unit->notes)
            <div class="col-span-2 desk:basis-full">
                <dt class="text-sm text-muted">Catatan</dt>
                <dd class="max-w-[80ch] break-words whitespace-pre-line">{{ $unit->notes }}</dd>
            </div>
        @endif
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <x-panel title="Riwayat alat">
            <ol class="rows">
                @foreach ($history as $line)
                    @php($movement = $line->movement)
                    <li wire:key="line-{{ $line->id }}" @class(['grid gap-x-4 gap-y-1 desk:grid-cols-[112px_minmax(0,1fr)]', 'text-muted' => $movement->isCancelled()])>
                        <p class="text-sm text-muted">{{ $movement->moved_on->translatedFormat('j M Y') }}</p>
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                @if ($movement->canBeOpenedBy(auth()->user()))
                                    <a href="{{ $movement->url() }}" class="link">{{ $movement->type->label() }}</a>
                                @else
                                    <span style="font-weight: 600">{{ $movement->type->label() }}</span>
                                @endif
                                @if ($movement->isCancelled())
                                    <x-tag>Dibatalkan</x-tag>
                                @endif
                            </p>
                            <p class="text-sm break-words">{{ $movement->summary() }}</p>
                            @if ($line->condition_before !== null && $line->condition_before !== $line->condition_after)
                                <p class="text-sm">Kondisi berubah dari {{ Str::lower($line->condition_before->label()) }} menjadi {{ Str::lower($line->condition_after->label()) }}.</p>
                            @endif
                            @if ($line->notes ?? $movement->notes)
                                <p class="text-sm break-words text-muted">{{ collect([$line->notes, $movement->notes])->filter()->join('. ') }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </x-panel>

        <div class="grid gap-5">
            @if ($more !== [])
                <x-panel title="Tindakan lain">
                    <ul class="rows">
                        @foreach ($more as $type)
                            <li>
                                <a href="{{ $formUrl($type) }}" class="link">{{ $type->action() }}</a>
                                <p class="text-sm text-muted">{{ $type->description() }}</p>
                            </li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif

            <x-panel title="Pemakaian">
                @if ($usages->isEmpty())
                    <p class="px-[18px] py-3.5 text-sm text-muted">Belum ada pemakaian yang dicatat.</p>
                @else
                    <ul class="rows">
                        @foreach ($usages as $usage)
                            <li wire:key="usage-{{ $usage->id }}" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                                <div class="min-w-0">
                                    <a href="{{ route('equipment.usage.day', [$usage->project, $usage->used_on->toDateString()]) }}" class="link">{{ $usage->used_on->translatedFormat('D, j M Y') }}</a>
                                    <p class="text-sm break-words text-muted">{{ collect([$usage->project->name, $usage->notes])->filter()->join('. ') }}</p>
                                </div>
                                <p class="text-sm">{{ $usage->entry()->describe() }}</p>
                            </li>
                        @endforeach
                    </ul>
                    @if ($usageCount > $usages->count() && ! $showsAllUsages)
                        <p class="border-t border-line-soft px-[18px] py-3"><button type="button" class="link" wire:click="showAllUsages">Tampilkan semua ({{ IndonesianNumber::format($usageCount) }})</button></p>
                    @endif
                @endif
            </x-panel>
        </div>
    </div>

    @if ($canEdit)
        <x-dialog name="edit" title="Ubah data alat">
            <form novalidate wire:submit="save">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Merek, tipe, atau tahun" name="description" wire:model="description" maxlength="200" optional />
                    <x-input label="Nomor seri atau nomor inventaris" name="serial_number" wire:model="serial_number" maxlength="100" optional />
                    <x-input label="Catatan" name="notes" wire:model="notes" maxlength="500" optional />
                    <p class="text-sm text-muted">Lokasi, status, dan kondisi berubah lewat serah terima, supaya riwayatnya lengkap.</p>
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canSetCost)
        <x-dialog name="cost" title="Harga perolehan">
            <form novalidate wire:submit="saveCost">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Harga beli unit ini (Rp)" name="acquisition_cost" inputmode="decimal" wire:model="acquisition_cost" hint="Untuk catatan aset. Biaya proyek dihitung dari tarif internal, bukan dari harga ini." optional />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="saveCost">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
