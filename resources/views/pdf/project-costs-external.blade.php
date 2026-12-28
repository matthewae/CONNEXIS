{{-- At most 60 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use Brick\Math\BigDecimal;
    use Illuminate\Support\Collection;

    $sum = fn (Collection $rows) => $rows->reduce(fn (BigDecimal $sum, array $row) => $sum->plus((string) $row['total_price']), BigDecimal::zero());
    $total = array_reduce($sections, fn (BigDecimal $total, array $section) => $total->plus($sum($section['rows'])), BigDecimal::zero());
@endphp

@extends('pdf.report')

@section('report')
    <h2>Jumlah per bidang</h2>
    <table class="fixed">
        <thead>
            <tr>
                <th>Bidang</th>
                <th style="width: 30%" class="number">Jumlah harga</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sections as $section)
                <tr>
                    <td>{{ $section['name'] }}</td>
                    <td class="number">{{ IndonesianNumber::rupiah($sum($section['rows'])) }}</td>
                </tr>
            @endforeach
            <tr class="sum">
                <td>Jumlah</td>
                <td class="number">{{ IndonesianNumber::rupiah($total) }}</td>
            </tr>
        </tbody>
    </table>

    @foreach ($sections as $section)
        <h2>{{ $section['name'] }}</h2>
        @foreach ($section['rows']->chunk(60) as $part)
            <table class="fixed">
                <thead>
                    <tr>
                        <th style="width: 6%">No.</th>
                        <th>Uraian</th>
                        <th style="width: 14%">Kode</th>
                        <th style="width: 27%" class="number">Volume</th>
                        <th style="width: 20%" class="number">Jumlah harga</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="nowrap">{{ $row['item_code'] }}</td>
                            <td class="number">{{ $row['unit'] === '' ? '' : IndonesianNumber::format($row['quantity'])." {$row['unit']}" }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($row['total_price']) }}</td>
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="3">Jumlah {{ $section['name'] }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($sum($section['rows'])) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endforeach

    @if ($timings !== [])
        <p class="advice" style="margin-top: 8pt">{{ implode(' ', $timings) }}</p>
    @endif

    <table class="signatures">
        <tr>
            <td>Dibuat oleh<br><b>{{ $company->name() ?: 'CONNEXIS' }}</b><div class="space"></div>........................................</td>
            <td>Diperiksa oleh<br><b>{{ $project->client->name }}</b><div class="space"></div>........................................</td>
        </tr>
    </table>
@endsection
