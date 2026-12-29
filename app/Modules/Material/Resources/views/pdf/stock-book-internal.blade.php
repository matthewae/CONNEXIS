{{-- One small table per item. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Inventory\Contracts\MovementType;
    use Illuminate\Support\Carbon;

    $date = fn (object $row): string => Carbon::parse($row->occurred_on)->translatedFormat('j M Y');
    $quantity = fn ($value): string => IndonesianNumber::format(round((float) $value, 4));
@endphp

@extends('pdf.report')

@section('report')
    @foreach ($rows->chunkWhile(fn (object $row, int $key, $chunk): bool => $row->item_id === $chunk->last()->item_id) as $movements)
        @php
            $first = $movements->first();
            $before = round($first->remaining - $first->quantity_in + $first->quantity_out, 4);
        @endphp
        <h2 class="item">{{ $first->item_name }} <span class="label">{{ $first->item_code }}, dalam {{ $first->unit_symbol }}</span></h2>
        @foreach ($movements->chunk(60) as $part)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 10%">Tanggal masuk</th>
                        <th style="width: 9%" class="number">Jumlah masuk</th>
                        <th style="width: 11%; padding-left: 12pt">Tanggal keluar</th>
                        <th style="width: 9%" class="number">Jumlah keluar</th>
                        <th style="width: 7%" class="number">Sisa stok</th>
                        <th style="width: 18%; padding-left: 12pt">Bukti</th>
                        <th>Keterangan</th>
                        @if ($showsValues)
                            <th style="width: 9%" class="number">Nilai barang</th>
                            <th style="width: 10%" class="number">Nilai sisa stok</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @if ($loop->first && $before != 0)
                        <tr class="before">
                            <td colspan="4">Stok sebelum {{ $filter->from->translatedFormat('j M Y') }}</td>
                            <td class="number">{{ $quantity($before) }}</td>
                            <td colspan="{{ $showsValues ? 3 : 2 }}"></td>
                            @if ($showsValues)
                                <td class="number">{{ IndonesianNumber::rupiah(round($first->remaining_value - ($first->quantity_in > 0 ? $first->value : -$first->value), 2)) }}</td>
                            @endif
                        </tr>
                    @endif
                    @foreach ($part as $row)
                        <tr>
                            <td>{{ $row->quantity_in > 0 ? $date($row) : '' }}</td>
                            <td class="number">{{ $row->quantity_in > 0 ? $quantity($row->quantity_in) : '' }}</td>
                            <td style="padding-left: 12pt">{{ $row->quantity_out > 0 ? $date($row) : '' }}</td>
                            <td class="number">{{ $row->quantity_out > 0 ? $quantity($row->quantity_out) : '' }}</td>
                            <td class="number"><b>{{ $quantity($row->remaining) }}</b></td>
                            <td style="padding-left: 12pt">{{ $row->reference_number }}</td>
                            <td>{{ implode(', ', array_filter([$row->reverses_id === null ? MovementType::from($row->type)->label() : null, $row->vendor_name, $row->description])) }}</td>
                            @if ($showsValues)
                                <td class="number">{{ IndonesianNumber::rupiah($row->value) }}</td>
                                <td class="number">{{ IndonesianNumber::rupiah(round((float) $row->remaining_value, 2)) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endforeach
@endsection
