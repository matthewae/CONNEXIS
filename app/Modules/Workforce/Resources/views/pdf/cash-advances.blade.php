{{-- At most 60 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\Reports\CashAdvanceReport;
    use Brick\Math\BigDecimal;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Collection;

    $rupiah = fn ($value): string => (float) (string) $value === 0.0 ? '-' : IndonesianNumber::rupiah($value);
    $sum = fn (Collection $rows, string $column): string => $rupiah($rows->reduce(fn (BigDecimal $sum, object $row) => $sum->plus((string) $row->{$column}), BigDecimal::zero()));
@endphp

@extends('pdf.report')

@section('report')
    <h2 class="item">Per pekerja</h2>
    @foreach ($balances->chunk(60) as $rows)
        <table class="dense fixed">
            <thead>
                <tr>
                    <th style="width: 5%">No.</th>
                    <th>Nama</th>
                    <th style="width: 15%" class="number">Sisa sebelum {{ $filter->from->translatedFormat('j M') }}</th>
                    <th style="width: 15%" class="number">Kasbon baru</th>
                    <th style="width: 15%" class="number">Dipotong dari upah</th>
                    <th style="width: 15%" class="number">Dikembalikan tunai</th>
                    <th style="width: 15%" class="number">Sisa per {{ $filter->until->translatedFormat('j M') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $index => $row)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $row->worker_name }}<br><span class="label">{{ $row->worker_code }}, {{ $row->position_name }}</span></td>
                        <td class="number">{{ $rupiah($row->owed_before) }}</td>
                        <td class="number">{{ $rupiah($row->given) }}</td>
                        <td class="number">{{ $rupiah($row->deducted) }}</td>
                        <td class="number">{{ $rupiah($row->returned) }}</td>
                        <td class="number"><b>{{ $rupiah($row->owed_after) }}</b></td>
                    </tr>
                @endforeach
                @if ($loop->last)
                    <tr class="sum">
                        <td></td>
                        <td>Jumlah</td>
                        @foreach (['owed_before', 'given', 'deducted', 'returned', 'owed_after'] as $column)
                            <td class="number">{{ $sum($balances, $column) }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach

    <h2 class="item">Rincian per tanggal</h2>
    @forelse ($movements->chunk(60) as $rows)
        <table class="dense fixed">
            <thead><tr><th style="width: 13%">Tanggal</th><th style="width: 20%">Nama</th><th>Keterangan</th><th style="width: 14%" class="number">Kasbon</th><th style="width: 14%" class="number">Pengembalian</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ Carbon::parse($row->occurred_on)->translatedFormat('j M Y') }}</td>
                        <td>{{ $row->worker_name }}</td>
                        <td>{{ CashAdvanceReport::event($row->kind) }}{{ $row->note === null ? ' di proyek lain' : ', '.$row->note }}<br><span class="label">{{ $row->number }}</span></td>
                        <td class="number">{{ (float) $row->given > 0 ? $rupiah($row->given) : '' }}</td>
                        <td class="number">{{ (float) $row->repaid > 0 ? $rupiah($row->repaid) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="advice">Tidak ada kasbon baru dan tidak ada pengembalian pada periode ini.</p>
    @endforelse
@endsection
