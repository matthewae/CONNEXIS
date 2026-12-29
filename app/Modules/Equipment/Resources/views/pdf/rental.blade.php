@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Procurement\Contracts\TaxMode;
@endphp

@extends('pdf.layout')

@section('content')
    <h1>Pesanan sewa alat</h1>
    <p class="intro">Nomor {{ $rental->number }}, masa sewa {{ $rental->starts_on->translatedFormat('j F Y') }} sampai {{ $rental->ends_on->translatedFormat('j F Y') }}</p>

    <table class="facts">
        <tr>
            <td>
                <span class="label">Kepada</span><br>
                <b>{{ $rental->vendor->name }}</b>
                @if ($rental->vendor->address)<br>{{ $rental->vendor->address }}@endif
                @if ($rental->vendor->contact_name)<br>Untuk {{ $rental->vendor->contact_name }}@endif
                @if ($rental->vendor->phone)<br>{{ $rental->vendor->phone }}@endif
            </td>
            <td>
                <span class="label">Dikirim ke</span><br>
                <b>{{ $project->name }}</b>
                @if ($rental->delivery_address)<br>{{ $rental->delivery_address }}@endif
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr><th style="width: 22pt">No.</th><th>Alat</th><th class="number">Jumlah</th><th class="number">Lama</th><th class="number">Tarif per unit</th><th class="number">Jumlah harga</th></tr>
        </thead>
        <tbody>
            @foreach ($rental->items as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td><b>{{ $line->item->name }}</b>@if ($line->item->specification)<br><span class="advice">{{ $line->item->specification }}</span>@endif @if ($line->notes)<br>{{ $line->notes }}@endif</td>
                    <td class="number">{{ $line->quantity }} unit</td>
                    <td class="number">{{ IndonesianNumber::format($line->duration) }} {{ $line->rate_basis->noun() }}</td>
                    <td class="number">{{ IndonesianNumber::rupiah($line->rate) }}</td>
                    <td class="number">{{ IndonesianNumber::rupiah($line->line_total) }}</td>
                </tr>
            @endforeach
            @if ((float) $rental->mobilization_cost > 0)
                <tr><td>{{ $rental->items->count() + 1 }}</td><td><b>Mobilisasi dan demobilisasi</b></td><td class="number">1 kali</td><td></td><td class="number">{{ IndonesianNumber::rupiah($rental->mobilization_cost) }}</td><td class="number">{{ IndonesianNumber::rupiah($rental->mobilization_cost) }}</td></tr>
            @endif
        </tbody>
    </table>

    <table class="totals">
        @if ($rental->tax_mode !== TaxMode::None)
            <tr><td>Dasar pengenaan pajak</td><td class="number">{{ IndonesianNumber::rupiah($rental->tax_base) }}</td></tr>
            <tr><td>PPN {{ IndonesianNumber::format($rental->tax_rate) }}%{{ $rental->tax_mode === TaxMode::Inclusive ? ' (sudah termasuk)' : '' }}</td><td class="number">{{ IndonesianNumber::rupiah($rental->tax_total) }}</td></tr>
        @endif
        <tr class="grand"><td>Perkiraan nilai</td><td class="number">{{ IndonesianNumber::rupiah($rental->grand_total) }}</td></tr>
    </table>

    <p class="advice" style="margin-top: 10pt">Sewa dihitung sejak alat diterima di lokasi sampai alat dikembalikan, menurut berita acara serah terima.</p>

    @if ($rental->terms)
        <h2>Syarat</h2>
        <p>{!! nl2br(e($rental->terms)) !!}</p>
    @endif

    <table class="signatures">
        <tr>
            <td>Dibuat oleh<div class="space"></div><b>{{ $rental->author->name }}</b></td>
            @foreach ($approvals as $approval)
                <td>Disetujui oleh<div class="space"></div><b>{{ $approval->user->name }}</b><br><span class="advice">{{ $approval->created_at->translatedFormat('j F Y') }}</span></td>
            @endforeach
            <td>Diterima vendor<div class="space"></div><b>{{ $rental->vendor->contact_name ?? '........................' }}</b></td>
        </tr>
    </table>
@endsection
