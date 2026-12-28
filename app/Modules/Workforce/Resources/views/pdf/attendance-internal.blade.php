{{-- One table for each week, because Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\AttendanceStatus;
    use App\Modules\Workforce\RecapLine;

    $days = fn (float $days): string => IndonesianNumber::format($days, 2);
    $rates = fn (RecapLine $line): string => implode(', ', array_map(IndonesianNumber::rupiah(...), $line->wage->rates));
    $amount = fn (RecapLine $line): string => $line->wage->amount === null ? 'Tarif belum diisi' : IndonesianNumber::rupiah($line->wage->amount);
    $total = $recap->total();
@endphp

@extends('pdf.report')

@section('report')
    @foreach ($recap->weeks as $week)
        <h2 class="item">{{ $week->from->translatedFormat('j M') }} sampai {{ $week->until->translatedFormat('j M Y') }}</h2>
        @foreach ($week->lines->chunk(60) as $lines)
            <table class="dense fixed days">
                <thead>
                    <tr>
                        <th style="width: 3.5%">No.</th>
                        <th>Nama</th>
                        <th style="width: 15%">Jabatan</th>
                        <th style="width: 8%">Golongan</th>
                        @foreach ($week->dates() as $date)
                            <th style="width: 4%" @class(['center', 'off' => $week->isDayOff($date)])>{{ $date->translatedFormat('D') }}<br>{{ $date->day }}</th>
                        @endforeach
                        <th style="width: 8%" class="number">Hari kerja</th>
                        @if ($showsWages)
                            <th style="width: 11%" class="number">Tarif harian</th>
                            <th style="width: 11%" class="number">Upah</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $index => $line)
                        @php($marks = $line->entries->keyBy(fn (object $entry): string => substr($entry->work_date, 0, 10)))
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $line->workerName }}</td>
                            <td>{{ $line->positionName }}</td>
                            <td>{{ $line->class->label() }}</td>
                            @foreach ($week->dates() as $date)
                                <td @class(['center', 'off' => $week->isDayOff($date)])>{{ ($entry = $marks->get($date->toDateString())) === null ? '' : AttendanceStatus::from($entry->status)->mark() }}</td>
                            @endforeach
                            <td class="number">{{ $days($line->days()) }}</td>
                            @if ($showsWages)
                                <td class="number">{{ $rates($line) }}</td>
                                <td @class(['number', 'wait' => $line->wage->amount === null])>{{ $amount($line) }}</td>
                            @endif
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        @php($sum = RecapLine::merge($week->lines))
                        <tr class="sum">
                            <td></td>
                            <td colspan="3">Orang yang bekerja</td>
                            @foreach ($week->dates() as $date)
                                <td class="center">{{ $week->peopleOn($date) ?: '' }}</td>
                            @endforeach
                            <td class="number">{{ $days($sum->days()) }}</td>
                            @if ($showsWages)
                                <td></td>
                                <td class="number">{{ $sum->wage->amount === null ? 'Belum lengkap' : $amount($sum) }}</td>
                            @endif
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endforeach
    <p class="advice" style="margin-top: 6pt">H hadir, ½ setengah hari, I izin, S sakit, A alpa.@if ($showsWages) Kolom abu-abu adalah hari libur, yang dibayar per jam menurut aturan kerja di hari libur. Upah di sini dihitung dari tarif yang tercatat saat laporan dibuat, dan belum termasuk lembur, tambahan, dan potongan. Upah yang sudah disetujui ada di Rekap upah.@endif</p>

    @if ($recap->weeks->count() > 1)
        <h2 class="item">Jumlah per pekerja</h2>
        @foreach ($recap->workers()->chunk(60) as $lines)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 4%">No.</th><th>Nama</th><th style="width: 22%">Jabatan</th><th style="width: 14%">Golongan</th><th style="width: 12%" class="number">Hari kerja</th>
                        @if ($showsWages)<th style="width: 18%" class="number">Upah</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $index => $line)
                        <tr>
                            <td>{{ $index + 1 }}</td><td>{{ $line->workerName }}</td><td>{{ $line->positionName }}</td><td>{{ $line->class->label() }}</td><td class="number">{{ $days($line->days()) }}</td>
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
                <th>Jabatan</th><th style="width: 14%">Golongan</th><th style="width: 12%" class="number">Orang</th><th style="width: 12%" class="number">Hari kerja</th>
                @if ($showsWages)<th style="width: 18%" class="number">Upah</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($recap->positions() as $line)
                <tr>
                    <td>{{ $line->positionName }}</td><td>{{ $line->class->label() }}</td><td class="number">{{ $line->people() }}</td><td class="number">{{ $days($line->days()) }}</td>
                    @if ($showsWages)<td class="number">{{ $amount($line) }}</td>@endif
                </tr>
            @endforeach
            <tr class="sum">
                <td colspan="2">Jumlah</td><td class="number">{{ $total->people() }}</td><td class="number">{{ $days($total->days()) }}</td>
                @if ($showsWages)<td class="number">{{ $total->wage->amount === null ? 'Belum lengkap' : $amount($total) }}</td>@endif
            </tr>
        </tbody>
    </table>
@endsection
