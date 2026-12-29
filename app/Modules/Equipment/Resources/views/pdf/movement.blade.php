@php
    use App\Modules\Equipment\MovementType;

    $type = $movement->type;
    $place = fn ($project) => $project?->name ?? 'Gudang perusahaan';
@endphp

@extends('pdf.layout')

@section('content')
    <h1>{{ $type->isHandover() || $type === MovementType::Register ? 'Berita acara serah terima alat' : 'Berita acara alat' }}</h1>
    <p class="intro">{{ $type->label() }}. Nomor {{ $movement->number }}, tanggal {{ $movement->moved_on->translatedFormat('j F Y') }}</p>

    <table class="facts">
        <tr>
            <td>
                <span class="label">{{ $type === MovementType::Transfer ? 'Dari' : 'Lokasi' }}</span><br>
                <b>{{ $place($movement->fromProject ?? ($type === MovementType::Transfer ? null : $movement->toProject)) }}</b>
                @if ($movement->handed_by)<br>Diserahkan {{ $movement->handed_by }}@endif
            </td>
            <td>
                @if ($type === MovementType::Transfer)
                    <span class="label">Ke</span><br><b>{{ $place($movement->toProject) }}</b>
                    @if ($movement->received_by)<br>Diterima {{ $movement->received_by }}@endif
                @elseif ($movement->received_by)
                    <span class="label">Diterima oleh</span><br><b>{{ $movement->received_by }}</b>
                @endif
                @if ($movement->due_on)<br>Kembali paling lambat {{ $movement->due_on->translatedFormat('j F Y') }}@endif
            </td>
        </tr>
    </table>

    @if ($movement->notes)
        <p><span class="label">Keterangan:</span> {{ $movement->notes }}</p>
    @endif

    @foreach ($lines->chunk(40) as $chunk)
        <table>
            <thead>
                <tr><th style="width: 22pt">No.</th><th>Alat</th><th>Kode</th><th>Nomor seri</th><th>Kondisi</th><th>Catatan</th></tr>
            </thead>
            <tbody>
                @foreach ($chunk as $line)
                    <tr>
                        <td>{{ $loop->parent->index * 40 + $loop->iteration }}</td>
                        <td><b>{{ $line->unit->item->name }}</b>@if ($line->unit->description)<br><span class="advice">{{ $line->unit->description }}</span>@endif</td>
                        <td class="nowrap">{{ $line->unit->code }}</td>
                        <td>{{ $line->unit->serial_number }}</td>
                        <td>{{ $line->condition_after->label() }}</td>
                        <td>{{ $line->notes }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    @if ($type === MovementType::Issue)
        <p class="advice">Pemakai menjaga alat ini dan mengembalikannya dalam kondisi yang sama, kecuali aus karena pemakaian biasa. Kerusakan atau kehilangan segera dilaporkan ke petugas alat.</p>
    @endif

    <table class="signatures">
        <tr>
            @if ($type->isHandover() || $type === MovementType::Register)
                <td>Yang menyerahkan<div class="space"></div><b>{{ $movement->handed_by ?? '........................' }}</b></td>
                <td>Yang menerima<div class="space"></div><b>{{ $movement->received_by ?? '........................' }}</b></td>
            @else
                <td>Dilaporkan oleh<div class="space"></div><b>{{ $movement->author->name }}</b></td>
            @endif
            <td>Mengetahui<div class="space"></div><b>........................</b></td>
        </tr>
    </table>
@endsection
