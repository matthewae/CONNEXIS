@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\Reports\AttendanceReport;

    $dayUrl = fn ($date) => route('workforce.attendance.day', [$project, $date->toDateString()]);
    $weekUrl = fn ($date) => route('workforce.attendance.index', [$project, 'minggu' => $date->toDateString()]);
    $isCurrentWeek = today()->between($from, $until);
@endphp

<div>
    <x-page-head title="Absensi">
        <x-slot:intro>{{ $from->translatedFormat('j M') }} sampai {{ $until->translatedFormat('j M Y') }}, satu periode upah.</x-slot:intro>
        <x-slot:actions>
            <a href="{{ $weekUrl($from->copy()->subWeek()) }}" class="btn"><x-icon name="left" /> Minggu lalu</a>
            @if (! $isCurrentWeek)
                <a href="{{ $weekUrl($from->copy()->addWeek()) }}" class="btn">Minggu berikutnya <x-icon name="right" /></a>
            @endif
            @if ($canPrint)
                <a href="{{ route('projects.reports.index', [$project, 'laporan' => AttendanceReport::KEY, 'dari' => $from->toDateString(), 'sampai' => $until->toDateString()]) }}" class="btn"><x-icon name="print" /> Cetak atau Excel</a>
            @endif
            @if ($canManage)
                <a href="{{ $dayUrl(today()) }}" class="btn btn-main max-desk:basis-full!"><x-icon name="clipboard" /> Isi absensi hari ini</a>
            @endif
        </x-slot:actions>
    </x-page-head>

    <ul class="panel mb-5 grid desk:grid-cols-7" aria-label="Hari dalam periode ini">
        @foreach ($days as $weekDay)
            <li class="border-line-soft max-desk:border-b max-desk:last:border-b-0 desk:border-r desk:last:border-r-0">
                @if ($weekDay->isFuture())
                    <div class="flex h-full items-start justify-between gap-3 px-[18px] py-3 text-muted desk:block desk:px-3.5">
                        <p style="font-weight: 600">{{ $weekDay->date->translatedFormat('D j M') }}</p>
                        <p class="text-sm desk:mt-1">{{ $weekDay->summary() }}</p>
                    </div>
                @else
                    <a href="{{ $dayUrl($weekDay->date) }}" class="flex h-full items-start justify-between gap-3 px-[18px] py-3 text-ink no-underline hover:bg-petrol-50 desk:block desk:px-3.5" @if ($weekDay->date->isToday()) aria-current="date" @endif>
                        <p @class(['shrink-0 whitespace-nowrap', 'flag' => $weekDay->needsAttention()]) style="font-weight: 640">{{ $weekDay->date->isToday() ? 'Hari ini' : $weekDay->date->translatedFormat('D j M') }}</p>
                        <p class="text-sm text-muted max-desk:text-right desk:mt-1">{{ $weekDay->summary() }}</p>
                    </a>
                @endif
            </li>
        @endforeach
    </ul>

    <div class="grid gap-5">
        <x-panel title="Hari kerja per orang">
            @if ($workers->isEmpty())
                <x-empty title="Belum ada pekerja di periode ini">
                    Tambahkan pekerja ke proyek ini supaya absensinya bisa diisi.
                    <x-slot:actions><a href="{{ route('workforce.crew.index', $project) }}" class="btn btn-main">Buka pekerja proyek</a></x-slot:actions>
                </x-empty>
            @else
                <div class="overflow-x-auto">
                    <table class="week-table">
                        <thead>
                            <tr>
                                <th scope="col">Pekerja</th>
                                @foreach ($days as $weekDay)
                                    <th scope="col"><abbr title="{{ $weekDay->date->translatedFormat('l, j F Y') }}">{{ $weekDay->date->translatedFormat('D') }}</abbr></th>
                                @endforeach
                                <th scope="col">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($workers as $worker)
                                <tr wire:key="worker-{{ $worker->id }}">
                                    <th scope="row">
                                        <a href="{{ route('workforce.workers.show', $worker) }}" class="link">{{ $worker->name }}</a>
                                        <span class="block text-sm font-normal text-muted">{{ $worker->position->name }}, {{ $worker->class->label() }}</span>
                                    </th>
                                    @foreach ($days as $weekDay)
                                        @php($record = $records->get($worker->id)?->get($weekDay->date->toDateString()))
                                        <td>
                                            @if ($record)
                                                <span class="mark" data-status="{{ $record->status->value }}" title="{{ $record->entry()->describe() }}"><span aria-hidden="true">{{ $record->status->mark() }}</span><span class="sr-only">{{ $record->status->label() }}</span></span>
                                            @else
                                                <span class="mark" aria-hidden="true"></span><span class="sr-only">Belum diisi</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td data-total>{{ IndonesianNumber::format((string) ($totals->get($worker->id) ?? 0), 1) }}<span class="desk:hidden"> hari</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="flex flex-wrap gap-x-4 gap-y-1.5 border-t border-line-soft px-[18px] py-3 text-sm text-muted">
                    @foreach ($statuses as $status)
                        <span class="flex items-center gap-1.5"><span class="mark" data-status="{{ $status->value }}" aria-hidden="true">{{ $status->mark() }}</span> {{ $status->label() }}</span>
                    @endforeach
                </p>
            @endif
        </x-panel>

        @if ($corrections->isNotEmpty())
            <x-panel title="Koreksi absensi">
                <ul class="rows">
                    @foreach ($corrections as $correction)
                        <li wire:key="correction-{{ $correction->id }}" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1.5">
                            <div class="min-w-0 flex-[1_1_240px]">
                                <a href="{{ route('workforce.corrections.show', [$project, $correction]) }}" class="link">{{ $correction->work_date->translatedFormat('l, j F Y') }}</a>
                                <p class="text-sm break-words text-muted">{{ $correction->lines_count }} pekerja, diajukan {{ $correction->requester->name }}. {{ $correction->reason }}</p>
                            </div>
                            <x-tag :tone="$correction->status->tone()">{{ $correction->status->label() }}</x-tag>
                        </li>
                    @endforeach
                </ul>
            </x-panel>
        @endif
    </div>
</div>
