{{-- One small table per item. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use Illuminate\Support\Carbon;

    $date = fn (object $row): string => Carbon::parse($row->occurred_on)->translatedFormat('j M Y');
    $quantity = fn ($value, string $unit): string => IndonesianNumber::format(round((float) $value, 4)).' '.$unit;
@endphp

@extends('pdf.report')

@section('report')
    @foreach ($rows->chunkWhile(fn (object $row, int $key, $chunk): bool => $row->item_id === $chunk->last()->item_id) as $movements)
        @php
            $first = $movements->first();
            $before = round($first->remaining - $first->quantity_in + $first->quantity_out, 4);
        @endphp
        <h2 class="item">{{ $first->item_name }} <span class="label">{{ $first->item_code }}</span></h2>
        @foreach ($movements->chunk(60) as $part)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 20%">Tanggal masuk</th>
                        <th style="width: 20%" class="number">Jumlah masuk</th>
                        <th style="width: 20%; padding-left: 24pt">Tanggal keluar</th>
                        <th style="width: 20%" class="number">Jumlah keluar</th>
                        <th style="width: 20%" class="number">Sisa stok</th>
                    </tr>
                </thead>
                <tbody>
                    @if ($loop->first && $before != 0)
                        <tr class="before">
                            <td colspan="4">Stok sebelum {{ $filter->from->translatedFormat('j M Y') }}</td>
                            <td class="number">{{ $quantity($before, $first->unit_symbol) }}</td>
                        </tr>
                    @endif
                    @foreach ($part as $row)
                        <tr>
                            <td>{{ $row->quantity_in > 0 ? $date($row) : '' }}</td>
                            <td class="number">{{ $row->quantity_in > 0 ? $quantity($row->quantity_in, $row->unit_symbol) : '' }}</td>
                            <td style="padding-left: 24pt">{{ $row->quantity_out > 0 ? $date($row) : '' }}</td>
                            <td class="number">{{ $row->quantity_out > 0 ? $quantity($row->quantity_out, $row->unit_symbol) : '' }}</td>
                            <td class="number"><b>{{ $quantity($row->remaining, $row->unit_symbol) }}</b></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endforeach
@endsection
