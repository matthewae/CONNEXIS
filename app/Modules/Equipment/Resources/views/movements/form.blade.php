@php
    use App\Modules\Equipment\Livewire\UnitIndex;
    use App\Modules\Equipment\MovementType;

    $cancel = $project ? route('equipment.site.index', $project) : route('equipment.units.index', ['lokasi' => UnitIndex::STORE]);
    $labels = match ($type) {
        MovementType::Transfer => ['Yang menyerahkan', 'Yang menerima'],
        MovementType::Issue => ['Yang menyerahkan', 'Pemakai yang menerima'],
        MovementType::Return => ['Pemakai yang mengembalikan', 'Yang menerima'],
        MovementType::Repair => ['Yang menyerahkan', 'Bengkel atau teknisi'],
        MovementType::Repaired => ['Bengkel atau teknisi', 'Yang menerima'],
        MovementType::ReturnToVendor => ['Yang menyerahkan', 'Penerima dari vendor'],
        default => null,
    };
@endphp

<div class="max-w-[960px]">
    <x-page-head :title="$type->action()" :back="$cancel" :back-label="$project?->name ?? 'Daftar alat'">
        <x-slot:intro>{{ $type->description() }}</x-slot:intro>
    </x-page-head>

    @if ($units->isEmpty())
        <x-panel>
            <x-empty title="Tidak ada alat untuk dicatat di sini">
                {{ $project ? 'Di proyek ini' : 'Di gudang perusahaan' }} tidak ada alat yang bisa dicatat sebagai "{{ $type->label() }}".
                <x-slot:actions><a href="{{ $cancel }}" class="btn">Kembali</a></x-slot:actions>
            </x-empty>
        </x-panel>
    @else
        <form novalidate wire:submit="save" class="grid gap-5">
            <x-panel title="Keterangan">
                <div class="grid items-start gap-4 p-[18px] desk:grid-cols-2">
                    @if ($destinations !== null)
                        <x-select label="Dari {{ $project?->name ?? 'gudang perusahaan' }} ke" name="destination" wire:model.live="destination" required>
                            <option value="">Pilih tujuan</option>
                            @if ($project)
                                <option value="{{ UnitIndex::STORE }}">Gudang perusahaan</option>
                            @endif
                            @foreach ($destinations as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </x-select>
                        @if ($requests->isNotEmpty())
                            <x-select label="Untuk permintaan" name="requisition_id" wire:model.live="requisition_id" hint="Alat yang dikirim langsung mengurangi permintaan ini." optional>
                                <option value="">Tanpa permintaan</option>
                                @foreach ($requests as $id => $label)
                                    <option value="{{ $id }}">{{ $label }}</option>
                                @endforeach
                            </x-select>
                        @else
                            <div class="max-desk:hidden"></div>
                        @endif
                    @endif
                    <x-date-input label="Tanggal" name="moved_on" wire:model="moved_on" />
                    @if ($type === MovementType::Issue)
                        <x-date-input label="Kembali paling lambat" name="due_on" wire:model="due_on" hint="Yang lewat tanggal ini diberi tanda." optional />
                    @else
                        <div class="max-desk:hidden"></div>
                    @endif
                    @if ($labels)
                        <x-input :label="$labels[0]" name="handed_by" wire:model="handed_by" maxlength="120" autocomplete="off" optional />
                        <x-input :label="$labels[1]" name="received_by" wire:model="received_by" maxlength="120" autocomplete="off" :optional="$type !== MovementType::Issue" />
                    @endif
                    <x-input
                        :label="match ($type) {
                            MovementType::Repair => 'Kerusakannya',
                            MovementType::Lost => 'Kapan terakhir terlihat dan apa yang terjadi',
                            MovementType::Dispose => 'Alasan dihapus',
                            default => 'Catatan',
                        }"
                        name="notes" wire:model="notes" maxlength="500" field-class="desk:col-span-2" :optional="! $type->needsReason()"
                    />
                </div>
            </x-panel>

            <section class="panel" x-data="{ query: '' }">
                <header class="panel-head">
                    <h2>Alat</h2>
                    <p class="text-sm text-muted" aria-live="polite"><span x-text="Object.values($wire.rows).filter((row) => row.selected).length">0</span> dipilih</p>
                    @if (count($units) > 12)
                        <div class="w-full">
                            <label for="find" class="sr-only">Cari alat di daftar ini</label>
                            <input id="find" type="search" class="control" placeholder="Cari nama, kode, atau nomor seri" autocomplete="off" x-model="query">
                        </div>
                    @endif
                </header>
                @error('rows')
                    <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560" role="alert">{{ $message }}</p>
                @enderror
                <ul class="rows">
                    @foreach ($units as $unit)
                        <li wire:key="unit-{{ $unit->id }}" class="grid gap-x-5 gap-y-2.5 desk:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]"
                            x-show="! query || @js(Str::lower("{$unit->item->name} {$unit->code} {$unit->serial_number} {$unit->description} {$unit->holder_name}")).includes(query.trim().toLowerCase())">
                            <label class="flex min-w-0 items-start gap-3 py-1">
                                <input type="checkbox" class="check mt-0.5" wire:model="rows.{{ $unit->id }}.selected">
                                <span class="min-w-0">
                                    <span class="block break-words"><span style="font-weight: 640">{{ $unit->item->name }}</span> @if (in_array($unit->item_id, $wanted, true)) <x-tag class="ml-1">Diminta</x-tag> @endif</span>
                                    <span class="block text-sm break-words text-muted">{{ collect([$unit->code, $unit->description, $unit->serial_number])->filter()->join(', ') }}</span>
                                    @if ($unit->holder_name)
                                        <span class="block text-sm break-words">Dipakai {{ $unit->holder_name }}</span>
                                    @endif
                                </span>
                            </label>
                            <div class="grid grid-cols-[150px_minmax(0,1fr)] items-start gap-2" x-cloak x-show="$wire.rows[{{ $unit->id }}]?.selected">
                                @if ($type->asksCondition())
                                    <div>
                                        <label for="condition-{{ $unit->id }}" class="mb-1 block text-sm text-muted" style="font-weight: 560">Kondisi</label>
                                        <select id="condition-{{ $unit->id }}" class="control" wire:model="rows.{{ $unit->id }}.condition">
                                            @foreach ($conditions as $option)
                                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                                <div @class(['col-span-2' => ! $type->asksCondition()])>
                                    <label for="notes-{{ $unit->id }}" class="mb-1 block text-sm text-muted" style="font-weight: 560">Catatan <span class="font-normal">(boleh kosong)</span></label>
                                    <input id="notes-{{ $unit->id }}" type="text" maxlength="300" class="control" wire:model="rows.{{ $unit->id }}.notes">
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>

            <div class="flex justify-end gap-2 max-desk:*:flex-1">
                <a href="{{ $cancel }}" class="btn">Batal</a>
                <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
            </div>
        </form>
    @endif
</div>
