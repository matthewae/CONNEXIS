@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Procurement\Contracts\TaxMode;
@endphp

@extends('pdf.layout')

@section('content')
    <h1>Pesanan pembelian (PO)</h1>
    <p class="intro">Nomor {{ $order->number }}, tanggal {{ $order->ordered_on->translatedFormat('j F Y') }}</p>

    <table class="facts">
        <tr>
            <td>
                <span class="label">Kepada</span><br>
                <b>{{ $order->vendor->name }}</b>
                @if ($order->vendor->address)<br>{{ $order->vendor->address }}@endif
                @if ($order->vendor->contact_name)<br>Untuk {{ $order->vendor->contact_name }}@endif
                @if ($order->vendor->phone)<br>{{ $order->vendor->phone }}@endif
            </td>
            <td>
                <span class="label">Dikirim ke</span><br>
                <b>{{ $project->name }}</b>
                @if ($order->delivery_address)<br>{{ $order->delivery_address }}@endif
                @if ($order->delivery_on)<br>Paling lambat {{ $order->delivery_on->translatedFormat('j F Y') }}@endif
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr><th style="width: 22pt">No.</th><th>Barang</th><th class="number">Jumlah</th><th class="number">Harga satuan</th><th class="number">Potongan</th><th class="number">Jumlah harga</th></tr>
        </thead>
        <tbody>
            @foreach ($order->items as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td><b>{{ $line->item->name }}</b>@if ($line->item->specification)<br><span class="advice">{{ $line->item->specification }}</span>@endif @if ($line->notes)<br>{{ $line->notes }}@endif</td>
                    <td class="number">{{ IndonesianNumber::format($line->quantity) }} {{ $line->unit->symbol }}</td>
                    <td class="number">{{ IndonesianNumber::rupiah($line->unit_price) }}</td>
                    <td class="number">{{ (float) $line->discount_rate > 0 ? IndonesianNumber::format($line->discount_rate).'%' : '' }}</td>
                    <td class="number">{{ IndonesianNumber::rupiah($line->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @if ((float) $order->discount_total > 0)
            <tr><td>Harga barang</td><td class="number">{{ IndonesianNumber::rupiah($order->subtotal) }}</td></tr>
            <tr><td>Potongan</td><td class="number">-{{ IndonesianNumber::rupiah($order->discount_total) }}</td></tr>
        @endif
        @if ($order->tax_mode !== TaxMode::None)
            <tr><td>Dasar pengenaan pajak</td><td class="number">{{ IndonesianNumber::rupiah($order->tax_base) }}</td></tr>
            <tr><td>PPN {{ IndonesianNumber::format($order->tax_rate) }}%{{ $order->tax_mode === TaxMode::Inclusive ? ' (sudah termasuk)' : '' }}</td><td class="number">{{ IndonesianNumber::rupiah($order->tax_total) }}</td></tr>
        @endif
        <tr class="grand"><td>Jumlah akhir</td><td class="number">{{ IndonesianNumber::rupiah($order->grand_total) }}</td></tr>
    </table>

    @if ($order->terms)
        <h2>Syarat</h2>
        <p>{!! nl2br(e($order->terms)) !!}</p>
    @endif

    <table class="signatures">
        <tr>
            <td>Dibuat oleh<div class="space"></div><b>{{ $order->author->name }}</b></td>
            @foreach ($approvals as $approval)
                <td>Disetujui oleh<div class="space"></div><b>{{ $approval->user->name }}</b><br><span class="advice">{{ $approval->created_at->translatedFormat('j F Y') }}</span></td>
            @endforeach
            <td>Diterima vendor<div class="space"></div><b>{{ $order->vendor->contact_name ?? '........................' }}</b></td>
        </tr>
    </table>
@endsection
