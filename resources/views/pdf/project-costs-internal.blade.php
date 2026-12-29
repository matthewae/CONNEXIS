{{-- At most 60 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use Brick\Math\BigDecimal;

    $rupiah = IndonesianNumber::rupiah(...);
@endphp

@extends('pdf.report')

@section('report')
    @if ($gaps !== [])
        <p class="wait">Belum masuk di rekap ini:<br>{!! implode('<br>', array_map(e(...), $gaps)) !!}</p>
    @endif

    <h2>Jumlah per bidang</h2>
    <table class="fixed">
        <thead>
            <tr>
                <th>Bidang</th>
                <th style="width: 17%" class="number">Biaya yang ditagihkan</th>
                <th style="width: 19%" class="number">Ditanggung perusahaan</th>
                <th style="width: 16%" class="number">Jumlah biaya</th>
                <th style="width: 16%" class="number">Harga klien</th>
                <th style="width: 16%" class="number">Selisih</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sections as $section)
                <tr>
                    <td>{{ $section['name'] }}</td>
                    @include('pdf.cost-totals', ['totals' => $section['totals']])
                </tr>
            @endforeach
            <tr class="sum">
                <td>Jumlah</td>
                @include('pdf.cost-totals')
            </tr>
        </tbody>
    </table>
    <p class="advice" style="margin-top: 6pt">
        Selisih adalah harga klien dikurangi seluruh biaya, termasuk yang ditanggung perusahaan.
        @if ($totals->unpriced > 0) Selisih baru dihitung setelah semua biaya yang ditagihkan punya harga klien. @endif
        {{ implode(' ', $timings) }}
    </p>

    @foreach ($sections as $section)
        <h2>{{ $section['name'] }}</h2>
        @foreach ($section['rows']->chunk(60) as $part)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 4%">No.</th>
                        <th>Uraian</th>
                        <th style="width: 10%">Kode</th>
                        <th style="width: 18%" class="number">Volume</th>
                        <th style="width: 14%" class="number">Biaya</th>
                        <th style="width: 14%" class="number">Harga klien</th>
                        <th style="width: 13%" class="number">Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="nowrap">{{ $row['item_code'] }}</td>
                            <td class="number">{{ $row['unit'] === '' ? '' : IndonesianNumber::format($row['quantity'])." {$row['unit']}" }}</td>
                            <td class="number">{{ $rupiah($row['total_cost']) }}</td>
                            @if (! $row['is_chargeable'])
                                <td class="number advice" colspan="2">Ditanggung perusahaan</td>
                            @elseif ((int) $row['unpriced'] > 0)
                                <td class="number wait" colspan="2">{{ $row['total_price'] === null ? 'Belum ada harga klien' : 'Harga klien belum lengkap' }}</td>
                            @else
                                <td class="number">{{ $rupiah($row['total_price']) }}</td>
                                <td class="number">{{ $rupiah(BigDecimal::of((string) $row['total_price'])->minus((string) $row['total_cost'])) }}</td>
                            @endif
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="3">Jumlah {{ $section['name'] }}</td>
                            <td class="number">{{ $rupiah($section['totals']->cost()) }}</td>
                            <td class="number">{{ $rupiah($section['totals']->price) }}</td>
                            <td class="number">{{ $section['totals']->difference() === null ? 'Belum lengkap' : $rupiah($section['totals']->difference()) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endforeach
@endsection
