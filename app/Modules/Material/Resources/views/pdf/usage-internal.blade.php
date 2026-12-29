{{-- At most 60 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use Brick\Math\BigDecimal;
    use Illuminate\Support\Collection;

    [$charged, $carried] = [$charged->values(), $carried->values()];
    $sum = fn (Collection $rows, string $column) => $rows->reduce(fn (BigDecimal $sum, object $row) => $sum->plus((string) ($row->{$column} ?? 0)), BigDecimal::zero());
    $priced = $charged->whereNotNull('unit_price');
    $cost = $sum($charged, 'total_cost');
    $price = $sum($priced, 'total_price');
@endphp

@extends('pdf.report')

@section('report')
    @if ($charged->isNotEmpty())
        <h2>Dibayar klien</h2>
        @foreach ($charged->chunk(60) as $part)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 4%">No.</th>
                        <th>Nama barang</th>
                        <th style="width: 10%">Kode</th>
                        <th style="width: 11%" class="number">Volume</th>
                        <th style="width: 13%" class="number">Biaya</th>
                        <th style="width: 14%" class="number">Harga klien satuan</th>
                        <th style="width: 13%" class="number">Harga klien</th>
                        <th style="width: 12%" class="number">Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row->item_name }}</td>
                            <td class="nowrap">{{ $row->item_code }}</td>
                            <td class="number">{{ IndonesianNumber::format($row->quantity) }} {{ $row->unit_symbol }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($row->total_cost) }}</td>
                            @if ($row->unit_price === null)
                                <td class="number wait" colspan="3">Belum ada harga klien</td>
                            @else
                                <td class="number">{{ IndonesianNumber::rupiah($row->unit_price) }}</td>
                                <td class="number">{{ IndonesianNumber::rupiah($row->total_price) }}</td>
                                <td class="number">{{ IndonesianNumber::rupiah(BigDecimal::of((string) $row->total_price)->minus((string) $row->total_cost)) }}</td>
                            @endif
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="3">Jumlah</td>
                            <td class="number">{{ IndonesianNumber::rupiah($cost) }}</td>
                            <td></td>
                            <td class="number">{{ IndonesianNumber::rupiah($price) }}</td>
                            <td class="number">{{ $priced->count() === $charged->count() ? IndonesianNumber::rupiah($price->minus($cost)) : 'Belum lengkap' }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endif

    @if ($carried->isNotEmpty())
        <h2>Ditanggung perusahaan</h2>
        <p class="advice">Selisih saat stok dicocokkan. Tidak ditagihkan ke klien dan tidak ada di versi eksternal.</p>
        @foreach ($carried->chunk(60) as $part)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 4%">No.</th>
                        <th>Nama barang</th>
                        <th style="width: 14%">Kode</th>
                        <th style="width: 18%" class="number">Volume</th>
                        <th style="width: 20%" class="number">Biaya</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row->item_name }}</td>
                            <td class="nowrap">{{ $row->item_code }}</td>
                            <td class="number">{{ IndonesianNumber::format($row->quantity) }} {{ $row->unit_symbol }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($row->total_cost) }}</td>
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="3">Jumlah</td>
                            <td class="number">{{ IndonesianNumber::rupiah($sum($carried, 'total_cost')) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endif
@endsection
