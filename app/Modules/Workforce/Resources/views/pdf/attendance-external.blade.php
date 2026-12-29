{{-- One table for each week, because Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;

    $days = fn (float $days): string => IndonesianNumber::format($days, 2);
@endphp

@extends('pdf.report')

@section('report')
    @foreach ($recap->weeks as $week)
        <h2 class="item">{{ $week->from->translatedFormat('j M') }} sampai {{ $week->until->translatedFormat('j M Y') }}</h2>
        @foreach ($week->lines->chunk(60) as $lines)
            <table class="dense fixed days">
                <thead>
                    <tr>
                        <th style="width: 5%">No.</th>
                        <th>Nama</th>
                        <th style="width: 21%">Jabatan</th>
                        @foreach ($week->dates() as $date)
                            <th style="width: 5.4%" class="center">{{ $date->translatedFormat('D') }}<br>{{ $date->day }}</th>
                        @endforeach
                        <th style="width: 11%" class="number">Hari kerja</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $index => $line)
                        @php($marks = $line->entries->keyBy(fn (object $entry): string => substr($entry->work_date, 0, 10)))
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $line->workerName }}</td>
                            <td>{{ $line->positionName }}</td>
                            @foreach ($week->dates() as $date)
                                <td class="center">{{ ($entry = $marks->get($date->toDateString())) === null ? '' : ((float) $entry->day_fraction < 1 ? '½' : 'H') }}</td>
                            @endforeach
                            <td class="number">{{ $days($line->days()) }}</td>
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="2">Orang yang bekerja</td>
                            @foreach ($week->dates() as $date)
                                <td class="center">{{ $week->peopleOn($date) ?: '' }}</td>
                            @endforeach
                            <td class="number">{{ $days($week->lines->sum(fn ($line) => $line->days())) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endforeach
    <p class="advice" style="margin-top: 6pt">H hadir sehari penuh, ½ hadir setengah hari.</p>

    @if ($recap->weeks->count() > 1)
        <h2 class="item">Jumlah per pekerja</h2>
        @foreach ($recap->workers()->chunk(60) as $lines)
            <table class="dense fixed">
                <thead><tr><th style="width: 5%">No.</th><th>Nama</th><th style="width: 32%">Jabatan</th><th style="width: 16%" class="number">Hari kerja</th></tr></thead>
                <tbody>
                    @foreach ($lines as $index => $line)
                        <tr><td>{{ $index + 1 }}</td><td>{{ $line->workerName }}</td><td>{{ $line->positionName }}</td><td class="number">{{ $days($line->days()) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif

    <h2 class="item">Jumlah per jabatan</h2>
    <table class="dense fixed">
        <thead><tr><th>Jabatan</th><th style="width: 16%" class="number">Orang</th><th style="width: 16%" class="number">Hari kerja</th></tr></thead>
        <tbody>
            @foreach ($recap->positions() as $line)
                <tr><td>{{ $line->positionName }}</td><td class="number">{{ $line->people() }}</td><td class="number">{{ $days($line->days()) }}</td></tr>
            @endforeach
            <tr class="sum"><td>Jumlah</td><td class="number">{{ $recap->total()->people() }}</td><td class="number">{{ $days($recap->total()->days()) }}</td></tr>
        </tbody>
    </table>

    @include('workforce::pdf.client-signatures')
@endsection
