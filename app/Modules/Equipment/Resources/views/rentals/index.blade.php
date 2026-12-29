@php
    use App\Core\Support\IndonesianNumber;
@endphp

<div>
    <x-page-head title="Sewa alat" :back="route('projects.show', $project)" :back-label="$project->name">
        @if ($canCreate)
            <x-slot:actions><a href="{{ route('equipment.rentals.create', $project) }}" class="btn btn-main"><x-icon name="plus" /> Buat sewa</a></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nomor, vendor, atau nama alat</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_170px]">
                <label for="status" class="mb-1 block text-sm text-muted" style="font-weight: 560">Status</label>
                <select id="status" wire:model="status" class="control">
                    <option value="">Selain yang dibatalkan</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:w-full"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($rentals->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada sewa yang cocok' : 'Belum ada sewa alat'">
                @if ($isFiltered)
                    Ubah kata pencarian atau statusnya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @else
                    Sewa berisi vendor, alat, tarif, dan masa sewanya. Setelah disetujui, alat yang datang dicatat dari sini.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Sewa</th><th>Alat</th><th>Masa sewa</th>@if ($canSeePrices)<th class="text-right!">Perkiraan nilai</th>@endif<th>Status</th></tr></thead>
                <tbody>
                    @foreach ($rentals as $rental)
                        <tr wire:key="rental-{{ $rental->id }}">
                            <td>
                                <a href="{{ route('equipment.rentals.show', [$project, $rental]) }}" class="link">{{ $rental->number }}</a>
                                <span class="block text-sm break-words text-muted">{{ $rental->vendor->name }}</span>
                            </td>
                            <td data-label="Alat"><span class="min-w-0 break-words">{{ $rental->items->map(fn ($line) => "{$line->quantity} {$line->item->name}")->join(', ') }}</span></td>
                            <td data-label="Masa sewa"><span>{{ $rental->starts_on->translatedFormat('j M') }} sampai {{ $rental->ends_on->translatedFormat('j M Y') }}@if ($rental->isOverdue())<span class="flag block text-sm">Masa sewa sudah lewat</span>@endif</span></td>
                            @if ($canSeePrices)
                                <td data-label="Perkiraan nilai" class="desk:text-right">{{ IndonesianNumber::rupiah($rental->grand_total) }}</td>
                            @endif
                            <td data-label="Status"><x-tag :tone="$rental->status->tone()">{{ $rental->status->label() }}</x-tag></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $rentals->links() }}
        @endif
    </x-panel>
</div>
