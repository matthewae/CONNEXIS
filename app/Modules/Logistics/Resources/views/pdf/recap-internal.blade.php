{{-- At most 60 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use Brick\Math\BigDecimal;

    $sum = fn ($rows, Closure $amount) => $rows->reduce(fn (BigDecimal $sum, $row) => $sum->plus($amount($row)), BigDecimal::zero());
@endphp

@extends('pdf.report')

@section('report')
    @if ($gap)
        <p class="wait">{{ $gap }}</p>
    @endif

    @if ($orders->isNotEmpty())
        <h2>Angkutan yang selesai</h2>
        @foreach ($orders->chunk(60) as $part)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 4%">No.</th>
                        <th style="width: 9%">Selesai</th>
                        <th style="width: 16%">Order</th>
                        <th>Rute</th>
                        <th style="width: 23%">Muatan dan tarif</th>
                        <th style="width: 11%" class="number">Biaya</th>
                        <th style="width: 11%" class="number">Dibayar</th>
                        <th style="width: 11%" class="number">Sisa</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $order)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td class="nowrap">{{ $order->completed_on->translatedFormat('j M Y') }}</td>
                            <td>{{ $order->number }}<br><span class="advice">{{ $order->type->name }}, {{ $order->carrier() }}</span></td>
                            <td>{{ $order->origin }} ke {{ $order->destination }}@if ($order->vehicle_number)<br><span class="advice">{{ $order->vehicle_number }}</span>@endif</td>
                            <td>@foreach ($order->lines as $line){{ $line->description }}, {{ IndonesianNumber::format($line->actual_quantity ?? '0') }} {{ $line->unit->symbol }} x {{ IndonesianNumber::rupiah($line->rate ?? '0') }}@unless ($loop->last)<br>@endunless @endforeach</td>
                            <td class="number">{{ IndonesianNumber::rupiah($order->price()) }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($order->paid()) }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($order->unpaid()) }}</td>
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="4">Jumlah</td>
                            <td class="number">{{ IndonesianNumber::rupiah($sum($orders, fn ($order) => $order->price())) }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($sum($orders, fn ($order) => $order->paid())) }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($sum($orders, fn ($order) => $order->unpaid())) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
        <p class="advice" style="margin-top: 6pt">Dibayar dan sisa dihitung sampai laporan ini dicetak. Sisa dengan tanda minus berarti lebih bayar.</p>
    @endif

    @if ($payments->isNotEmpty())
        <h2>Pembayaran pada periode ini</h2>
        @foreach ($payments->chunk(60) as $part)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 4%">No.</th>
                        <th style="width: 11%">Tanggal</th>
                        <th style="width: 20%">Order</th>
                        <th style="width: 20%">Pelaksana</th>
                        <th style="width: 13%">Cara bayar</th>
                        <th>Keterangan</th>
                        <th style="width: 13%" class="number">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($part as $index => $payment)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td class="nowrap">{{ $payment->paid_on->translatedFormat('j M Y') }}</td>
                            <td>{{ $payment->order->number }}</td>
                            <td>{{ $payment->order->carrier() }}</td>
                            <td>{{ $payment->method->label() }}</td>
                            <td>{{ $payment->isRefund() ? collect(['Uang kembali', $payment->notes])->filter()->join('. ') : $payment->notes }}</td>
                            <td class="number">{{ IndonesianNumber::rupiah($payment->amount) }}</td>
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="5">Jumlah</td>
                            <td class="number">{{ IndonesianNumber::rupiah($sum($payments, fn ($payment) => $payment->amount)) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endif
@endsection
