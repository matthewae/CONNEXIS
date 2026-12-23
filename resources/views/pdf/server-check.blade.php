@extends('pdf.layout', ['title' => 'Pemeriksaan server'])

@section('content')
    <h1>Pemeriksaan server</h1>
    <p class="intro">Versi aplikasi: {{ $version }}. Laporan ini tidak memuat kata sandi, jadi aman dikirim saat meminta bantuan.</p>

    <table>
        <thead>
            <tr><th style="width: 24%">Yang diperiksa</th><th style="width: 58%">Hasil</th><th>Status</th></tr>
        </thead>
        <tbody>
            @foreach ($checks as $check)
                <tr>
                    <td><b>{{ $check->label }}</b></td>
                    <td>{{ $check->value }}@if ($check->advice)<br><span class="advice">{{ $check->advice }}</span>@endif</td>
                    <td class="{{ $check->state->tone() }}">{{ $check->state->label() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
