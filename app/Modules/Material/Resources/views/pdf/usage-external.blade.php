{{-- At most 60 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use Brick\Math\BigDecimal;

    $total = $rows->reduce(fn (BigDecimal $sum, object $row) => $sum->plus((string) $row->total_price), BigDecimal::zero());
@endphp

@extends('pdf.report')

@section('report')
    @foreach ($rows->chunk(60) as $part)
        <table class="fixed">
            <thead>
                <tr>
                    <th style="width: 6%">No.</th>
                    <th>Nama barang</th>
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
                        <td>{{ $row->item_name }}</td>
                        <td class="nowrap">{{ $row->item_code }}</td>
                        <td class="number">{{ IndonesianNumber::format($row->quantity) }} {{ $row->unit_symbol }}</td>
                        <td class="number">{{ IndonesianNumber::rupiah($row->unit_price) }}</td>
                        <td class="number">{{ IndonesianNumber::rupiah($row->total_price) }}</td>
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

    @if ($rows->contains(fn (object $row): bool => $row->quantity < 0))
        <p class="advice" style="margin-top: 8pt">Volume minus berarti barang dari periode sebelumnya dikembalikan.</p>
    @endif

    <table class="signatures">
        <tr>
            <td>Dibuat oleh<br><b>{{ $company->name() ?: 'CONNEXIS' }}</b><div class="space"></div>........................................</td>
            <td>Diperiksa oleh<br><b>{{ $project->client->name }}</b><div class="space"></div>........................................</td>
        </tr>
    </table>
@endsection
