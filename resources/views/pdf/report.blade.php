{{-- Frame of every report. ReportPrinter passes everything that is used here. --}}
@extends('pdf.layout')

@section('content')
    @if ($mark)
        <p class="mark">{{ $mark }}</p>
    @endif

    <h1>{{ $title }}</h1>
    <p class="intro">{{ $project->name }}, {{ $filter->period() }}</p>

    <table class="facts">
        <tr>
            <td>
                @if ($number)<span class="label">Nomor</span> <b>{{ $number }}</b><br>@endif
                @if ($replaces)<span class="label">Pengganti</span> {{ $replaces }}<br>@endif
                <span class="label">Pemberi kerja</span> {{ $project->client->name }}
                @if ($project->contract_number)<br><span class="label">Kontrak</span> {{ $project->contract_number }}@endif
            </td>
            <td>
                @if ($project->location)<span class="label">Lokasi</span> {{ $project->location }}<br>@endif
                @if ($category || $filter->search !== '')
                    <span class="label">Hanya sebagian barang</span> {{ implode(', ', array_filter([$category ? "kategori {$category}" : null, $filter->search !== '' ? "pencarian \"{$filter->search}\"" : null])) }}
                @endif
            </td>
        </tr>
    </table>

    @yield('report')
@endsection
