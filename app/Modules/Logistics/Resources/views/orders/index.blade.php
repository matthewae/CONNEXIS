@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Logistics\TransportStatus;
@endphp

<div>
    <x-page-head title="Angkutan" :back="route('projects.show', $project)" :back-label="$project->name">
        @if ($canCreate || $canManageTypes)
            <x-slot:actions>
                @if ($canManageTypes)
                    <a href="{{ route('logistics.types.index') }}" class="btn">Jenis angkutan</a>
                @endif
                @if ($canCreate)
                    <a href="{{ route('logistics.orders.create', $project) }}" class="btn btn-main"><x-icon name="plus" /> {{ $canSeeRates ? 'Buat order' : 'Minta angkutan' }}</a>
                @endif
            </x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nomor, muatan, lokasi, pelaksana, atau kendaraan</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_170px]">
                <label for="status" class="mb-1 block text-sm text-muted" style="font-weight: 560">Status</label>
                <select id="status" wire:model="status" class="control">
                    <option value="">Selain yang dibatalkan</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:w-full"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($orders->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada angkutan yang cocok' : 'Belum ada angkutan'">
                @if ($isFiltered)
                    Ubah kata pencarian atau statusnya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @elseif ($canSeeRates)
                    Order berisi muatan, rute, pelaksana, dan tarifnya. Setelah disetujui dan diangkut, volume aktualnya dicatat dari sini.
                @else
                    Tulis apa yang diangkut, dari mana, ke mana, dan kapan. Petugas Logistik mengisi pelaksananya.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Order</th><th>Muatan</th><th>Rute</th><th>Tanggal</th>@if ($canSeeRates)<th class="text-right!">Biaya</th>@endif<th>Status</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php($payment = $canSeeRates ? $order->paymentState() : null)
                        <tr wire:key="order-{{ $order->id }}">
                            <td>
                                <a href="{{ route('logistics.orders.show', [$project, $order]) }}" class="link">{{ $order->number }}</a>
                                <span class="block text-sm break-words text-muted">{{ $order->type->name }}. {{ $order->carrier() }}</span>
                            </td>
                            <td data-label="Muatan">
                                <span class="min-w-0 break-words">
                                    @foreach ($order->lines as $line)
                                        <span class="block">{{ $line->description }}, <span class="whitespace-nowrap">{{ IndonesianNumber::format($line->actual_quantity ?? $line->planned_quantity) }} {{ $line->unit->symbol }}</span></span>
                                    @endforeach
                                </span>
                            </td>
                            <td data-label="Rute"><span class="min-w-0 break-words">{{ $order->origin }} ke {{ $order->destination }}</span></td>
                            <td data-label="Tanggal"><span class="whitespace-nowrap">{{ ($order->completed_on ?? $order->transported_on)->translatedFormat('j M Y') }}@if ($order->isLate())<span class="flag block text-sm">Volume belum dicatat</span>@endif</span></td>
                            @if ($canSeeRates)
                                <td data-label="Biaya" class="desk:text-right">{{ $order->status === TransportStatus::Requested ? 'Belum diisi' : IndonesianNumber::rupiah($order->price()) }}</td>
                            @endif
                            <td data-label="Status">
                                <span class="flex flex-wrap gap-1.5 max-desk:justify-end">
                                    <x-tag :tone="$order->status->tone()">{{ $order->status->label() }}</x-tag>
                                    @if ($payment)
                                        <x-tag :tone="$payment->tone()">{{ $payment->label() }}</x-tag>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $orders->links() }}
        @endif
    </x-panel>
</div>
