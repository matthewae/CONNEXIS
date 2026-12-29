{{-- One table for each week, because Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Modules\Workforce\ClockTime;
    use App\Modules\Workforce\RecapLine;
    use Illuminate\Support\Carbon;
@endphp

@extends('pdf.report')

@section('report')
    @foreach ($recap->weeks as $week)
        <h2 class="item">{{ $week->from->translatedFormat('j M') }} sampai {{ $week->until->translatedFormat('j M Y') }}</h2>
        @foreach ($week->lines->chunk(20) as $lines)
            <table class="dense fixed">
                <thead><tr><th>Nama dan tanggal</th><th style="width: 12%" class="center">Mulai</th><th style="width: 12%" class="center">Selesai</th><th style="width: 20%" class="number">Lama</th></tr></thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr class="own"><td colspan="3">{{ $line->workerName }} <span class="label">{{ $line->positionName }}</span></td><td class="number">{{ ClockTime::duration($line->minutes()) }}</td></tr>
                        @foreach ($line->entries as $entry)
                            <tr class="detail"><td>{{ Carbon::parse($entry->work_date)->translatedFormat('D, j M Y') }}</td><td class="center">{{ ClockTime::write($entry->starts_at) }}</td><td class="center">{{ ClockTime::write($entry->ended_at) }}</td><td class="number">{{ ClockTime::duration($entry->minutes) }}</td></tr>
                        @endforeach
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum"><td colspan="3">Jumlah minggu ini</td><td class="number">{{ ClockTime::duration(RecapLine::merge($week->lines)->minutes()) }}</td></tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endforeach

    @if ($recap->weeks->count() > 1)
        <h2 class="item">Jumlah per pekerja</h2>
        @foreach ($recap->workers()->chunk(60) as $lines)
            <table class="dense fixed">
                <thead><tr><th style="width: 5%">No.</th><th>Nama</th><th style="width: 32%">Jabatan</th><th style="width: 22%" class="number">Jam lembur</th></tr></thead>
                <tbody>
                    @foreach ($lines as $index => $line)
                        <tr><td>{{ $index + 1 }}</td><td>{{ $line->workerName }}</td><td>{{ $line->positionName }}</td><td class="number">{{ ClockTime::duration($line->minutes()) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif

    <h2 class="item">Jumlah per jabatan</h2>
    <table class="dense fixed">
        <thead><tr><th>Jabatan</th><th style="width: 16%" class="number">Orang</th><th style="width: 22%" class="number">Jam lembur</th></tr></thead>
        <tbody>
            @foreach ($recap->positions() as $line)
                <tr><td>{{ $line->positionName }}</td><td class="number">{{ $line->people() }}</td><td class="number">{{ ClockTime::duration($line->minutes()) }}</td></tr>
            @endforeach
            <tr class="sum"><td>Jumlah</td><td class="number">{{ $recap->total()->people() }}</td><td class="number">{{ ClockTime::duration($recap->total()->minutes()) }}</td></tr>
        </tbody>
    </table>

    @include('workforce::pdf.client-signatures')
@endsection
