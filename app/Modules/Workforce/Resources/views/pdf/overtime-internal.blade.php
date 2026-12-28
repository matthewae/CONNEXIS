{{-- One table for each week, because Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\ClockTime;
    use App\Modules\Workforce\RecapLine;
    use Carbon\CarbonImmutable;

    $amount = fn (RecapLine $line): string => $line->wage->amount === null ? 'Tarif belum diisi' : IndonesianNumber::rupiah($line->wage->amount);
    $total = $recap->total();
@endphp

@extends('pdf.report')

@section('report')
    @foreach ($recap->weeks as $week)
        <h2 class="item">{{ $week->from->translatedFormat('j M') }} sampai {{ $week->until->translatedFormat('j M Y') }}</h2>
        @foreach ($week->lines->chunk(20) as $lines)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 26%">Nama dan tanggal</th>
                        <th>Pekerjaan</th>
                        <th style="width: 20%">Nomor surat</th>
                        <th style="width: 7%" class="center">Mulai</th>
                        <th style="width: 7%" class="center">Selesai</th>
                        <th style="width: 13%" class="number">Lama</th>
                        @if ($showsWages)<th style="width: 12%" class="number">Upah lembur</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr class="own">
                            <td colspan="5">{{ $line->workerName }} <span class="label">{{ $line->positionName }}, {{ $line->class->label() }}</span></td>
                            <td class="number">{{ ClockTime::duration($line->minutes()) }}</td>
                            @if ($showsWages)<td @class(['number', 'wait' => $line->wage->amount === null])>{{ $amount($line) }}</td>@endif
                        </tr>
                        @foreach ($line->entries as $entry)
                            <tr class="detail">
                                @php($date = CarbonImmutable::parse($entry->work_date))
                                <td>{{ $date->translatedFormat('D, j M Y') }}@if ($week->isDayOff($date)) (libur)@endif</td>
                                <td>{{ $entry->purpose }}</td>
                                <td>{{ $entry->number }}</td>
                                <td class="center">{{ ClockTime::write($entry->starts_at) }}</td>
                                <td class="center">{{ ClockTime::write($entry->ended_at) }}</td>
                                <td class="number">{{ ClockTime::duration($entry->minutes) }}</td>
                                @if ($showsWages)<td></td>@endif
                            </tr>
                        @endforeach
                    @endforeach
                    @if ($loop->last)
                        @php($sum = RecapLine::merge($week->lines))
                        <tr class="sum">
                            <td colspan="5">Jumlah minggu ini</td>
                            <td class="number">{{ ClockTime::duration($sum->minutes()) }}</td>
                            @if ($showsWages)<td class="number">{{ $sum->wage->amount === null ? 'Belum lengkap' : $amount($sum) }}</td>@endif
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endforeach

    @if ($showsWages)
        <p class="advice" style="margin-top: 6pt">Upah lembur dihitung dari tarif yang tercatat saat laporan dibuat. Upah yang sudah disetujui ada di Rekap upah.</p>
    @endif

    @if ($recap->weeks->count() > 1)
        <h2 class="item">Jumlah per pekerja</h2>
        @foreach ($recap->workers()->chunk(60) as $lines)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 4%">No.</th><th>Nama</th><th style="width: 22%">Jabatan</th><th style="width: 14%">Golongan</th><th style="width: 18%" class="number">Jam lembur</th>
                        @if ($showsWages)<th style="width: 18%" class="number">Upah lembur</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $index => $line)
                        <tr>
                            <td>{{ $index + 1 }}</td><td>{{ $line->workerName }}</td><td>{{ $line->positionName }}</td><td>{{ $line->class->label() }}</td><td class="number">{{ ClockTime::duration($line->minutes()) }}</td>
                            @if ($showsWages)<td class="number">{{ $amount($line) }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif

    <h2 class="item">Jumlah per jabatan</h2>
    <table class="dense fixed">
        <thead>
            <tr>
                <th>Jabatan</th><th style="width: 14%">Golongan</th><th style="width: 12%" class="number">Orang</th><th style="width: 18%" class="number">Jam lembur</th>
                @if ($showsWages)<th style="width: 18%" class="number">Upah lembur</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($recap->positions() as $line)
                <tr>
                    <td>{{ $line->positionName }}</td><td>{{ $line->class->label() }}</td><td class="number">{{ $line->people() }}</td><td class="number">{{ ClockTime::duration($line->minutes()) }}</td>
                    @if ($showsWages)<td class="number">{{ $amount($line) }}</td>@endif
                </tr>
            @endforeach
            <tr class="sum">
                <td colspan="2">Jumlah</td><td class="number">{{ $total->people() }}</td><td class="number">{{ ClockTime::duration($total->minutes()) }}</td>
                @if ($showsWages)<td class="number">{{ $total->wage->amount === null ? 'Belum lengkap' : $amount($total) }}</td>@endif
            </tr>
        </tbody>
    </table>
@endsection
