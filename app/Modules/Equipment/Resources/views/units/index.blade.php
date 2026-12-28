@php
    use App\Modules\Equipment\Livewire\UnitIndex;
    use App\Modules\Equipment\MovementType;
    use App\Modules\Equipment\Ownership;
@endphp

<div>
    <x-page-head title="Daftar alat">
        <x-slot:intro>Setiap alat yang dipakai berulang punya kode sendiri, jadi letak, pemakai, dan kondisinya selalu bisa ditelusuri.</x-slot:intro>
        <x-slot:actions>
            @if ($canSeeRates)
                <a href="{{ route('equipment.rates.index') }}" class="btn">Tarif internal</a>
            @endif
            @if ($canMoveFromStore)
                <a href="{{ route('equipment.store.movements.create', MovementType::Transfer->slug()) }}" class="btn">Kirim ke proyek</a>
            @endif
            @if ($canRegister)
                <a href="{{ route('equipment.units.create') }}" class="btn btn-main"><x-icon name="plus" /> Catat alat</a>
            @endif
        </x-slot:actions>
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="grid grid-cols-2 items-end gap-3 border-b border-line-soft px-[18px] py-3.5 desk:flex desk:flex-wrap" role="search">
            <div class="max-desk:col-span-2 desk:flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nama, kode, nomor seri, atau pemakai</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="max-desk:col-span-2 desk:flex-[1_1_170px]">
                <label for="place" class="mb-1 block text-sm text-muted" style="font-weight: 560">Lokasi</label>
                <select id="place" wire:model="place" class="control">
                    <option value="">Semua lokasi</option>
                    <option value="{{ UnitIndex::STORE }}">Gudang perusahaan</option>
                    @foreach ($projects as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="desk:flex-[1_1_140px]">
                <label for="status" class="mb-1 block text-sm text-muted" style="font-weight: 560">Status</label>
                <select id="status" wire:model="status" class="control">
                    <option value="">Yang masih ada</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="desk:flex-[1_1_130px]">
                <label for="ownership" class="mb-1 block text-sm text-muted" style="font-weight: 560">Kepemilikan</label>
                <select id="ownership" wire:model="ownership" class="control">
                    <option value="">Semua</option>
                    @foreach ($ownerships as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:col-span-2"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($units->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada alat yang cocok' : 'Belum ada alat'">
                @if ($isFiltered)
                    Coba kata yang lebih pendek, atau tampilkan semuanya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @else
                    Catat alat yang sudah dimiliki perusahaan di sini. Alat yang dibeli atau disewa lewat aplikasi masuk sendiri saat diterima.
                    @if ($canRegister)
                        <x-slot:actions><a href="{{ route('equipment.units.create') }}" class="btn btn-main">Catat alat</a></x-slot:actions>
                    @endif
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Alat</th><th>Lokasi</th><th>Status</th><th>Kondisi</th><th>Kepemilikan</th></tr></thead>
                <tbody>
                    @foreach ($units as $unit)
                        <tr wire:key="unit-{{ $unit->id }}">
                            <td>
                                <a href="{{ route('equipment.units.show', $unit) }}" class="link">{{ $unit->item->name }}</a>
                                <span class="block text-sm break-words text-muted">{{ collect([$unit->code, $unit->description, $unit->serial_number])->filter()->join(', ') }}</span>
                            </td>
                            <td data-label="Lokasi"><span class="min-w-0 break-words">{{ $unit->status->isActive() ? $unit->project?->name ?? 'Gudang perusahaan' : 'Sudah keluar' }}</span></td>
                            <td data-label="Status"><x-equipment::unit-status :$unit /></td>
                            <td data-label="Kondisi">{{ $unit->condition->label() }}</td>
                            <td data-label="Kepemilikan">{{ $unit->ownership->label() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $units->links() }}
        @endif
    </x-panel>
</div>
