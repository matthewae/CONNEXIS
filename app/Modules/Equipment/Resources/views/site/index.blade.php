@php
    use App\Modules\Equipment\Livewire\UnitIndex;
    use App\Modules\Equipment\MovementType;

    $dayUrl = fn ($date) => route('equipment.usage.day', [$project, $date->toDateString()]);
    $overdue = $units->filter->isOverdue();
@endphp

<div>
    <x-page-head title="Alat">
        <x-slot:intro>Alat yang sedang ada di proyek ini, milik sendiri dan sewaan.</x-slot:intro>
        <x-slot:actions>
            <a href="{{ route('equipment.movements.index', $project) }}" class="btn">Serah terima</a>
            @if ($canRecordUsage)
                <a href="{{ $dayUrl(today()) }}" class="btn btn-main"><x-icon name="clipboard" /> Isi pemakaian hari ini</a>
            @endif
        </x-slot:actions>
    </x-page-head>

    @if ($requested->isNotEmpty() || $arrivals->isNotEmpty() || $overdue->isNotEmpty() || $uncosted > 0)
        <div class="mb-5 grid gap-2.5">
            @foreach ($arrivals as $rental)
                <p class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">
                    <span class="flag min-w-0 break-words" style="font-weight: 600">Alat sewa {{ $rental->number }} belum datang semua: {{ $rental->items->filter(fn ($line) => isset($rental->expected()[$line->id]))->map(fn ($line) => "{$rental->expected()[$line->id]} {$line->item->name}")->join(', ') }}</span>
                    <a href="{{ route('equipment.rentals.receive', [$project, $rental]) }}" class="text-safety-ink underline" style="font-weight: 640">Catat kedatangan</a>
                </p>
            @endforeach
            @if ($overdue->isNotEmpty())
                <p class="rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">
                    <span class="flag break-words" style="font-weight: 600">{{ $overdue->count() }} alat terlambat dikembalikan: {{ $overdue->map(fn ($unit) => "{$unit->item->name} ({$unit->holder_name})")->join(', ') }}</span>
                </p>
            @endif
            @if ($uncosted > 0)
                <p class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">
                    <span class="flag" style="font-weight: 600">{{ $uncosted }} hari pakai alat belum punya biaya karena tarif internal atau jam pakainya belum diisi</span>
                    <a href="{{ route('equipment.rates.index') }}" class="text-safety-ink underline" style="font-weight: 640">Buka tarif internal</a>
                </p>
            @endif
        </div>
    @endif

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid gap-5">
            <x-panel title="Di proyek ini">
                @if ($units->isEmpty())
                    <x-empty title="Belum ada alat di proyek ini">
                        Alat masuk lewat kiriman dari gudang perusahaan, pembelian, atau sewa.
                        @if ($canManage)
                            <x-slot:actions><a href="{{ route('equipment.units.create', ['lokasi' => $project->id]) }}" class="btn">Catat alat yang sudah ada</a></x-slot:actions>
                        @endif
                    </x-empty>
                @else
                    <table class="data-table">
                        <thead><tr><th>Alat</th><th>Status</th><th>Kondisi</th><th>Kepemilikan</th></tr></thead>
                        <tbody>
                            @foreach ($units as $unit)
                                <tr wire:key="unit-{{ $unit->id }}">
                                    <td>
                                        <a href="{{ route('equipment.units.show', $unit) }}" class="link">{{ $unit->item->name }}</a>
                                        <span class="block text-sm break-words text-muted">{{ collect([$unit->code, $unit->description])->filter()->join(', ') }}</span>
                                    </td>
                                    <td data-label="Status"><x-equipment::unit-status :$unit /></td>
                                    <td data-label="Kondisi">{{ $unit->condition->label() }}</td>
                                    <td data-label="Kepemilikan">{{ $unit->ownership->label() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-panel>

            @if ($requested->isNotEmpty())
                <x-panel title="Diminta, belum dipenuhi">
                    <ul class="rows">
                        @foreach ($requested as $entry)
                            @php($request = $entry['request'])
                            <li wire:key="request-{{ $request->lineId }}" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                                <div class="min-w-0 flex-[1_1_240px]">
                                    <p class="break-words" style="font-weight: 640">{{ $request->count }} {{ $entry['item'] }}</p>
                                    <p class="text-sm break-words text-muted">{{ $request->number }}, dibutuhkan {{ $request->neededOn->translatedFormat('j M Y') }}. {{ $request->purpose }}</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    @if ($canSend)
                                        <a href="{{ route('equipment.store.movements.create', [MovementType::Transfer->slug(), 'ke' => $project->id, 'permintaan' => $request->requisitionId]) }}" class="btn btn-small">Kirim dari gudang</a>
                                    @endif
                                    @if ($canRent)
                                        <a href="{{ route('equipment.rentals.create', [$project, 'permintaan' => $request->requisitionId]) }}" class="btn btn-small">Sewa</a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif
        </div>

        <div class="grid gap-5">
            <x-panel title="Pemakaian harian">
                <ul class="rows">
                    @foreach ($days as $day)
                        <li class="flex items-start justify-between gap-3">
                            <a href="{{ $dayUrl($day['date']) }}" class="link">{{ $day['date']->isToday() ? 'Hari ini' : $day['date']->translatedFormat('D, j M') }}</a>
                            <p class="text-right text-sm">
                                @if ($day['recorded'] + $day['missing'] === 0)
                                    <span class="text-muted">Tidak ada alat</span>
                                @elseif ($day['missing'] === 0)
                                    {{ $day['recorded'] }} alat tercatat
                                @elseif ($day['recorded'] === 0 && $day['date']->isSunday())
                                    <span class="text-muted">Tidak ada catatan</span>
                                @else
                                    <span class="flag">{{ $day['missing'] }} belum diisi</span>
                                @endif
                            </p>
                        </li>
                    @endforeach
                </ul>
            </x-panel>

            @if ($types !== [])
                <x-panel title="Catat">
                    <ul class="rows">
                        @foreach ($types as $type)
                            <li>
                                <a href="{{ route('equipment.movements.create', [$project, $type->slug()]) }}" class="link">{{ $type->action() }}</a>
                                <p class="text-sm text-muted">{{ $type->description() }}</p>
                            </li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif
        </div>
    </div>
</div>
