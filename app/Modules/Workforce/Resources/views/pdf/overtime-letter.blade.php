@php
    use App\Modules\Workforce\ClockTime;
    use App\Modules\Workforce\OvertimeStatus;

    $isDone = $overtime->status === OvertimeStatus::Completed;
@endphp

@extends('pdf.layout')

@section('content')
    <h1>Surat perintah kerja lembur</h1>
    <p class="intro">Nomor {{ $overtime->number }}</p>

    <table class="facts">
        <tr>
            <td>
                <span class="label">Proyek</span> <b>{{ $project->name }}</b>
                @if ($project->location)<br><span class="label">Lokasi</span> {{ $project->location }}@endif
            </td>
            <td>
                <span class="label">Hari dan tanggal</span> <b>{{ $overtime->work_date->translatedFormat('l, j F Y') }}</b>
                <br><span class="label">Selesai paling lambat</span> {{ ClockTime::write($overtime->planned_end) }}
            </td>
        </tr>
    </table>
    <p>Pekerja di bawah ini ditugaskan bekerja lembur untuk <b>{{ $overtime->purpose }}</b>, dan menyatakan bersedia dengan menandatangani surat ini.</p>

    @foreach ($crew->chunk(40) as $members)
        <table class="dense fixed signing">
            <thead>
                <tr>
                    <th style="width: 5%">No.</th>
                    <th>Nama</th>
                    <th style="width: 10%" class="center">Mulai</th>
                    <th style="width: 19%" class="number">Rencana</th>
                    @if ($isDone)
                        <th style="width: 10%" class="center">Selesai</th>
                        <th style="width: 15%" class="number">Dikerjakan</th>
                    @endif
                    <th style="width: 21%; padding-left: 14pt">Tanda tangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($members as $index => $candidate)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $candidate->worker->name }}<br><span class="label">{{ $candidate->worker->position->name }}, {{ $candidate->worker_class->label() }}</span></td>
                        <td class="center">{{ ClockTime::write($candidate->starts_at) }}</td>
                        <td class="number">{{ ClockTime::duration(max(0, ClockTime::minutesBetween($candidate->starts_at, $overtime->planned_end))) }}</td>
                        @if ($isDone)
                            <td class="center">{{ $candidate->minutes > 0 ? ClockTime::write($candidate->ended_at) : '-' }}</td>
                            <td class="number">{{ $candidate->minutes > 0 ? ClockTime::duration($candidate->minutes) : 'Tidak jadi' }}</td>
                        @endif
                        <td style="padding-left: 14pt" class="label">{{ $index + 1 }}.</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <table class="signatures">
        <tr>
            <td>Dibuat oleh<div class="space"></div><b>{{ $overtime->author->name }}</b><br><span class="advice">{{ $overtime->created_at->translatedFormat('j F Y') }}</span></td>
            @foreach ($approvals as $approval)
                <td>Disetujui oleh<div class="space"></div><b>{{ $approval->user->name }}</b><br><span class="advice">{{ $approval->created_at->translatedFormat('j F Y') }}</span></td>
            @endforeach
        </tr>
    </table>
@endsection
