{{-- At most 60 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use Brick\Math\BigDecimal;
    use Illuminate\Support\Carbon;

    $total = $prices->reduce(fn (BigDecimal $sum, array $row) => $sum->plus((string) $row['total_price']), BigDecimal::zero());
@endphp

@extends('pdf.report')

@section('report')
    @if ($loads->isNotEmpty())
        <h2>Angkutan</h2>
        @foreach ($loads->chunk(60) as $part)
            <table class="fixed">
                <thead>
                    <tr>
                        <th style="width: 6%">No.</th>
                        <th style="width: 18%">Tanggal</th>
                        <th style="width: 24%">Jenis angkutan</th>
                        <th>Muatan</th>
                        <th style="width: 17%" class="number">Volume</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td class="nowrap">{{ Carbon::parse($row->completed_on)->translatedFormat('j M Y') }}</td>
                            <td>{{ $row->type_name }}</td>
                            <td>{{ $row->description }}</td>
                            <td class="number">{{ IndonesianNumber::format((string) $row->quantity) }} {{ $row->unit }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif

    @if ($prices->isNotEmpty())
        <h2>Harga</h2>
        @foreach ($prices->chunk(60) as $part)
            <table class="fixed">
                <thead>
                    <tr>
                        <th style="width: 6%">No.</th>
                        <th>Muatan</th>
                        <th style="width: 17%" class="number">Volume</th>
                        <th style="width: 20%" class="number">Harga satuan</th>
                        <th style="width: 20%" class="number">Jumlah harga</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="number">{{ IndonesianNumber::format($row['quantity']) }} {{ $row['unit'] }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($row['unit_price']) }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($row['total_price']) }}</td>
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="3">Jumlah</td>
                            <td class="number">{{ IndonesianNumber::rupiah($total) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endif

    <table class="signatures">
        <tr>
            <td>Dibuat oleh<br><b>{{ $company->name() ?: 'CONNEXIS' }}</b><div class="space"></div>........................................</td>
            <td>Diperiksa oleh<br><b>{{ $project->client->name }}</b><div class="space"></div>........................................</td>
        </tr>
    </table>
@endsection
