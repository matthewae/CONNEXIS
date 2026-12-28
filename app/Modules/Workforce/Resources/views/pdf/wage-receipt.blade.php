{{-- At most 40 rows per table. Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;

    $rupiah = fn ($value): string => (float) (string) $value === 0.0 ? '-' : IndonesianNumber::rupiah($value);
    $days = fn ($payslip): float => (float) $payslip->attendances->sum(fn ($day): float => (float) $day->day_fraction);
@endphp

@extends('pdf.layout')

@section('content')
    <p class="mark">{{ $mark }}</p>
    <h1>Tanda terima upah</h1>
    <p class="intro">{{ $project->name }}, {{ $period->label() }}, nomor {{ $period->number }}</p>

    @foreach ($sheet->payslips->values()->chunk(40) as $payslips)
        <table class="dense fixed signing">
            <thead>
                <tr>
                    <th style="width: 4%">No.</th>
                    <th>Nama</th>
                    <th style="width: 6%" class="number">Hari</th>
                    <th style="width: 10%" class="number">Kehadiran</th>
                    <th style="width: 9%" class="number">Lembur</th>
                    <th style="width: 9%" class="number">Tambahan</th>
                    <th style="width: 9%" class="number">Potongan lain</th>
                    <th style="width: 9%" class="number">Kasbon</th>
                    <th style="width: 11%" class="number">Diterima</th>
                    <th style="width: 16%; padding-left: 14pt">Tanda tangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payslips as $index => $payslip)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $payslip->worker->name }}<br><span class="label">{{ $payslip->worker->position->name }}</span></td>
                        <td class="number">{{ IndonesianNumber::format($days($payslip), 2) }}</td>
                        <td class="number">{{ $rupiah($payslip->attendance_earnings) }}</td>
                        <td class="number">{{ $rupiah($payslip->overtime_earnings) }}</td>
                        <td class="number">{{ $rupiah($payslip->other_earnings) }}</td>
                        <td class="number">{{ $rupiah($payslip->other_deductions) }}</td>
                        <td class="number">{{ $rupiah($payslip->cash_advance_deduction) }}</td>
                        <td class="number"><b>{{ $rupiah($payslip->net_pay) }}</b></td>
                        <td style="padding-left: 14pt" class="label">{{ $index + 1 }}. {{ $payslip->paid_on ? 'Dibayar '.$payslip->paid_on->translatedFormat('j M Y') : '' }}</td>
                    </tr>
                @endforeach
                @if ($loop->last)
                    <tr class="sum">
                        <td></td>
                        <td>Jumlah</td>
                        <td class="number">{{ IndonesianNumber::format($sheet->payslips->sum($days), 2) }}</td>
                        @foreach (['attendance_earnings', 'overtime_earnings', 'other_earnings', 'other_deductions', 'cash_advance_deduction', 'net_pay'] as $column)
                            <td class="number">{{ $rupiah($sheet->total($column)) }}</td>
                        @endforeach
                        <td></td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach
    <p class="advice" style="margin-top: 6pt">Terbilang: {{ IndonesianNumber::rupiahInWords($sheet->netPay()) }}</p>

    <table class="signatures">
        <tr>
            <td>Dibuat oleh<div class="space"></div><b>{{ $period->author->name }}</b></td>
            @foreach ($approvals as $approval)
                <td>Disetujui oleh<div class="space"></div><b>{{ $approval->user->name }}</b><br><span class="advice">{{ $approval->created_at->translatedFormat('j F Y') }}</span></td>
            @endforeach
            <td>Dibayar oleh<div class="space"></div>........................................</td>
        </tr>
    </table>
@endsection
