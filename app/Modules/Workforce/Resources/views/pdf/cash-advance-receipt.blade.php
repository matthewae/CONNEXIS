@php
    use App\Core\Support\IndonesianNumber;

    $worker = $advance->worker;
@endphp

@extends('pdf.layout')

@section('content')
    <h1>Tanda terima kasbon</h1>
    <p class="intro">Nomor {{ $advance->number }}</p>

    <table class="fixed">
        <tr><td style="width: 26%" class="advice">Nama pekerja</td><td><b>{{ $worker->name }}</b>, {{ $worker->code }}</td></tr>
        <tr><td class="advice">Jabatan</td><td>{{ $worker->position->name }}, {{ $worker->class->label() }}</td></tr>
        <tr><td class="advice">Proyek</td><td>{{ $project->name }}</td></tr>
        <tr><td class="advice">Keperluan</td><td>{{ $advance->purpose }}</td></tr>
        <tr><td class="advice">{{ $advance->paid_on ? 'Dibayar' : 'Jadwal bayar' }}</td><td>{{ ($advance->paid_on ?? $advance->pay_on)->translatedFormat('l, j F Y') }}</td></tr>
        <tr><td class="advice">Jumlah</td><td><b style="font-size: 12pt">{{ IndonesianNumber::rupiah($advance->amount) }}</b><br>{{ Str::ucfirst(IndonesianNumber::rupiahInWords($advance->amount)) }}</td></tr>
    </table>

    <p style="margin-top: 14pt">Kasbon ini dikembalikan lewat potongan upah mingguan, paling banyak {{ IndonesianNumber::format($cap) }}% dari pendapatan seminggu, sampai lunas.</p>

    <table class="signatures">
        <tr>
            @foreach ($approvals as $approval)
                <td>Disetujui oleh<div class="space"></div><b>{{ $approval->user->name }}</b><br><span class="advice">{{ $approval->created_at->translatedFormat('j F Y') }}</span></td>
            @endforeach
            <td>Dibayar oleh<div class="space"></div>@if ($advance->payer)<b>{{ $advance->payer->name }}</b>@else........................................@endif</td>
            <td>Diterima oleh<div class="space"></div><b>{{ $worker->name }}</b></td>
        </tr>
    </table>
@endsection
