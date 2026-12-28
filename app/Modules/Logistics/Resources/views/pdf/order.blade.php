@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Logistics\Actions\SaveOrder;
@endphp

@extends('pdf.layout')

@section('content')
    <h1>Order angkutan</h1>
    <p class="intro">Nomor {{ $order->number }}, untuk diangkut {{ $order->transported_on->translatedFormat('l, j F Y') }}</p>

    <table class="facts">
        <tr>
            <td>
                <span class="label">Diangkut oleh</span><br>
                <b>{{ $order->carrier() }}</b>
                @if ($order->vendor?->contact_name)<br>Untuk {{ $order->vendor->contact_name }}@endif
                @if ($order->vendor?->phone)<br>{{ $order->vendor->phone }}@endif
                @if ($order->vehicle_number)<br>Kendaraan {{ $order->vehicle_number }}@endif
            </td>
            <td>
                <span class="label">Untuk proyek</span><br>
                <b>{{ $project->name }}</b>
                <br>Penanggung jawab {{ $order->responsible_name }}
                @if ($order->purchase_order_reference)<br>Barang dari PO {{ $order->purchase_order_reference }}@endif
            </td>
        </tr>
        <tr>
            <td style="padding-top: 8pt"><span class="label">Dari</span><br><b>{{ $order->origin }}</b></td>
            <td style="padding-top: 8pt"><span class="label">Ke</span><br><b>{{ $order->destination }}</b></td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th style="width: 22pt">No.</th>
                <th>{{ $order->type->name }}</th>
                <th class="number">Volume</th>
                @if ($showsRates)
                    <th class="number">Tarif</th>
                    <th class="number">Perkiraan</th>
                @else
                    <th class="number" style="width: 110pt">Volume aktual</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($order->lines as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td><b>{{ $line->description }}</b></td>
                    <td class="number">{{ IndonesianNumber::format($line->planned_quantity) }} {{ $line->unit->symbol }}</td>
                    @if ($showsRates)
                        <td class="number">{{ IndonesianNumber::rupiah($line->rate ?? '0') }} per {{ $line->unit->symbol }}</td>
                        <td class="number">{{ IndonesianNumber::rupiah(SaveOrder::price($line->planned_quantity, $line->rate ?? '0')) }}</td>
                    @else
                        <td class="number">.................... {{ $line->unit->symbol }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($showsRates)
        <table class="totals">
            <tr class="grand"><td>Perkiraan biaya</td><td class="number">{{ IndonesianNumber::rupiah($order->estimated_total) }}</td></tr>
        </table>
        <p class="advice" style="margin-top: 10pt">Yang dibayar mengikuti volume yang benar-benar diangkut menurut surat jalan.</p>
    @endif

    @if ($order->notes)
        <h2>Catatan</h2>
        <p>{!! nl2br(e($order->notes)) !!}</p>
    @endif

    <table class="signatures">
        <tr>
            <td>Dibuat oleh<div class="space"></div><b>{{ $order->author->name }}</b></td>
            @foreach ($approvals as $approval)
                <td>Disetujui oleh<div class="space"></div><b>{{ $approval->user->name }}</b><br><span class="advice">{{ $approval->created_at->translatedFormat('j F Y') }}</span></td>
            @endforeach
            <td>{{ $showsRates ? 'Diterima pelaksana' : 'Sopir' }}<div class="space"></div>........................</td>
            @unless ($showsRates)
                <td>Penerima muatan<div class="space"></div>........................</td>
            @endunless
        </tr>
    </table>
@endsection
