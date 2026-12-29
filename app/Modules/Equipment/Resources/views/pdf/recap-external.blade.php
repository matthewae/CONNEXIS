{{-- At most 60 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use Brick\Math\BigDecimal;

    $total = $prices->reduce(fn (BigDecimal $sum, array $row) => $sum->plus((string) $row['total_price']), BigDecimal::zero());
@endphp

@extends('pdf.report')

@section('report')
    @if ($usage->isNotEmpty())
        <h2>Pemakaian alat</h2>
        @foreach ($usage->chunk(60) as $part)
            <table class="fixed">
                <thead>
                    <tr>
                        <th style="width: 6%">No.</th>
                        <th>Alat</th>
                        <th style="width: 14%">Kode</th>
                        <th style="width: 14%" class="number">Jumlah unit</th>
                        <th style="width: 14%" class="number">Hari pakai</th>
                        <th style="width: 14%" class="number">Jam pakai</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row->item_name }}</td>
                            <td class="nowrap">{{ $row->item_code }}</td>
                            <td class="number">{{ $row->units }}</td>
                            <td class="number">{{ IndonesianNumber::format((string) $row->days) }}</td>
                            <td class="number">{{ $row->hours === null ? '' : IndonesianNumber::format((string) $row->hours) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
        <p class="advice" style="margin-top: 6pt">Hari pakai dijumlahkan dari semua unit. Setengah hari dihitung 0,5.</p>
    @endif

    @if ($prices->isNotEmpty())
        <h2>Harga</h2>
        @foreach ($prices->chunk(60) as $part)
            <table class="fixed">
                <thead>
                    <tr>
                        <th style="width: 6%">No.</th>
                        <th>Alat</th>
                        <th style="width: 13%">Kode</th>
                        <th style="width: 15%" class="number">Volume</th>
                        <th style="width: 17%" class="number">Harga satuan</th>
                        <th style="width: 18%" class="number">Jumlah harga</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="nowrap">{{ $row['item_code'] }}</td>
                            <td class="number">{{ IndonesianNumber::format($row['quantity']) }} {{ $row['unit'] }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($row['unit_price']) }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($row['total_price']) }}</td>
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="4">Jumlah</td>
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
