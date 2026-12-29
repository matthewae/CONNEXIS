@php
    use App\Modules\Workforce\ClockTime;
    use App\Modules\Workforce\OvertimeStatus;
    use App\Modules\Workforce\Reports\OvertimeReport;
@endphp

<div>
    <x-page-head title="Lembur">
        <x-slot:intro>Orang yang bekerja setelah jam kerjanya selesai. Yang dibayar hanya jam yang benar-benar dikerjakan.</x-slot:intro>
        @if ($canPrint || $canManage)
            <x-slot:actions>
                @if ($canPrint)
                    <a href="{{ route('projects.reports.index', [$project, 'laporan' => OvertimeReport::KEY]) }}" class="btn"><x-icon name="print" /> Cetak atau Excel</a>
                @endif
                @if ($canManage)
                    <a href="{{ route('workforce.overtime.create', $project) }}" class="btn btn-main"><x-icon name="plus" /> Atur lembur</a>
                @endif
            </x-slot:actions>
        @endif
    </x-page-head>

    <div @class(['grid items-start gap-5', 'wide:grid-cols-[minmax(0,1fr)_330px]' => $turns->isNotEmpty()])>
        <x-panel>
            @if ($assignments->isEmpty())
                <x-empty title="Belum ada lembur">
                    @if ($canManage)
                        Isi dulu absensi hari ini, lalu pilih orangnya lewat undian atau pilih sendiri.
                    @else
                        Lembur di proyek ini akan tampil di sini.
                    @endif
                </x-empty>
            @else
                <table class="data-table">
                    <thead><tr><th>Lembur</th><th>Pekerja</th><th class="text-right!">Jumlah jam</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($assignments as $overtime)
                            @php($names = $overtime->crew->map(fn ($candidate) => $candidate->worker->name))
                            <tr wire:key="overtime-{{ $overtime->id }}">
                                <td>
                                    <a href="{{ route('workforce.overtime.show', [$project, $overtime]) }}" class="link">{{ $overtime->work_date->translatedFormat('l, j M Y') }}</a>
                                    <span class="block text-sm break-words text-muted">{{ $overtime->purpose }}, {{ Str::lower($overtime->method->label()) }}</span>
                                </td>
                                <td data-label="Pekerja"><span>{{ $names->count() }} orang <span class="block text-sm text-muted">{{ $names->take(2)->implode(', ') }}@if ($names->count() > 2), dan {{ $names->count() - 2 }} lagi @endif</span></span></td>
                                <td data-label="Jumlah jam" class="whitespace-nowrap desk:text-right">
                                    @if ($overtime->status === OvertimeStatus::Completed)
                                        {{ ClockTime::duration($overtime->crew->sum('minutes')) }}
                                    @else
                                        <span class="text-muted">Sampai {{ ClockTime::write($overtime->planned_end) }}</span>
                                    @endif
                                </td>
                                <td data-label="Status"><x-tag :tone="$overtime->awaitsHours() ? 'wait' : $overtime->status->tone()">{{ $overtime->awaitsHours() ? 'Jam belum diisi' : $overtime->status->label() }}</x-tag></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $assignments->links() }}
            @endif
        </x-panel>

        @if ($turns->isNotEmpty())
            <x-panel title="Giliran lembur">
                <p class="border-b border-line-soft px-[18px] py-3 text-sm text-muted">{{ $days }} hari terakhir, dari semua proyek. Yang paling jarang ada di atas dan paling berpeluang di undian berikutnya.</p>
                <ul class="rows max-wide:grid max-wide:grid-cols-1 desk:max-wide:grid-cols-2">
                    @foreach ($turns as $turn)
                        <li class="flex items-baseline justify-between gap-3 py-2!">
                            <span class="min-w-0"><span class="block break-words" style="font-weight: 600">{{ $turn['name'] }}</span><span class="block text-sm text-muted">{{ $turn['detail'] }}</span></span>
                            <span class="shrink-0 text-right text-sm {{ $turn['count'] === 0 ? 'text-muted' : '' }}">{{ $turn['count'] === 0 ? 'Belum pernah' : "{$turn['count']} kali" }}@if ($turn['minutes'] > 0)<span class="block text-muted">{{ ClockTime::duration($turn['minutes']) }}</span>@endif</span>
                        </li>
                    @endforeach
                </ul>
            </x-panel>
        @endif
    </div>
</div>
