@php
    use App\Core\Support\IndonesianNumber;

    $rupiah = IndonesianNumber::rupiah(...);
    $gaps = array_filter($recap->lines, fn ($line) => $line->gaps !== []);
    $width = count($recap->modules) > 3 ? 12 : 13;
@endphp

@extends('pdf.layout')

@section('content')
    <p class="mark">{{ $mark }}</p>
    <h1>{{ $title }}</h1>
    <p class="intro">{{ $folder->name }}, {{ $filter->period() }}</p>

    <table class="facts">
        <tr>
            <td><span class="label">Pemberi kerja</span> {{ $clients }}</td>
            <td><span class="label">Jumlah proyek</span> {{ count($recap->lines) }}</td>
        </tr>
    </table>

    @if ($limitedTo)
        <p class="wait">Hanya memuat proyek yang boleh dibuka {{ $limitedTo }}.</p>
    @endif
    @if ($gaps !== [])
        <p class="wait">Belum masuk di rekap ini:
            @foreach ($gaps as $line)
                <br>{{ $line->project->name }}: {{ implode(' ', $line->gaps) }}
            @endforeach
        </p>
    @endif

    <h2>Per proyek</h2>
    <table class="dense fixed">
        <thead>
            <tr>
                <th>Proyek</th>
                @foreach ($recap->modules as $name)
                    <th style="width: {{ $width }}%" class="number">{{ $name }}</th>
                @endforeach
                <th style="width: {{ $width }}%" class="number">Jumlah biaya</th>
                <th style="width: {{ $width }}%" class="number">Harga klien</th>
                <th style="width: {{ $width }}%" class="number">Selisih</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($recap->lines as $line)
                <tr>
                    <td>{{ $line->project->name }}<br><span class="label">{{ $line->project->code }}</span></td>
                    @foreach ($line->perModule as $totals)
                        <td class="number">{{ $rupiah($totals->cost()) }}</td>
                    @endforeach
                    <td class="number">{{ $rupiah($line->totals->cost()) }}</td>
                    <td class="number">{{ $rupiah($line->totals->price) }}</td>
                    @if ($line->totals->difference() === null)
                        <td class="number wait">Belum lengkap</td>
                    @else
                        <td class="number">{{ $rupiah($line->totals->difference()) }}</td>
                    @endif
                </tr>
            @endforeach
            <tr class="sum">
                <td>Jumlah</td>
                @foreach ($recap->perModule as $totals)
                    <td class="number">{{ $rupiah($totals->cost()) }}</td>
                @endforeach
                <td class="number">{{ $rupiah($recap->totals->cost()) }}</td>
                <td class="number">{{ $rupiah($recap->totals->price) }}</td>
                <td class="number">{{ $recap->totals->difference() === null ? 'Belum lengkap' : $rupiah($recap->totals->difference()) }}</td>
            </tr>
        </tbody>
    </table>

    @if ($recap->modules !== [])
        <h2>Semua proyek per bidang</h2>
        <table class="dense fixed">
            <thead>
                <tr>
                    <th>Bidang</th>
                    <th style="width: 17%" class="number">Biaya yang ditagihkan</th>
                    <th style="width: 19%" class="number">Ditanggung perusahaan</th>
                    <th style="width: 15%" class="number">Jumlah biaya</th>
                    <th style="width: 15%" class="number">Harga klien</th>
                    <th style="width: 15%" class="number">Selisih</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($recap->perModule as $module => $totals)
                    <tr>
                        <td>{{ $recap->modules[$module] }}</td>
                        @include('pdf.cost-totals', ['totals' => $totals])
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="advice" style="margin-top: 8pt">
        Selisih adalah harga klien dikurangi seluruh biaya, termasuk yang ditanggung perusahaan.
        @if ($recap->totals->unpriced > 0) Selisih baru dihitung setelah semua biaya yang ditagihkan punya harga klien. @endif
        {{ implode(' ', $recap->timings) }}
        Rincian setiap barang dan pekerjaan ada di Rekap biaya proyek masing-masing.
    </p>
@endsection
