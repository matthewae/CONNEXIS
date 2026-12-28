{{-- Every payslip stays on one page. Several fit on a sheet, with a line to cut along. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\ClockTime;
    use Brick\Math\BigDecimal;

    $rupiah = IndonesianNumber::rupiah(...);
@endphp

@extends('pdf.layout')

@section('masthead')
    <style>
        .slip { page-break-inside: avoid; }
        .cut { border-bottom: 0.75pt dashed #a9b9b6; margin-bottom: 9pt; padding-bottom: 9pt; }
        .slip .masthead { margin-bottom: 5pt; padding-bottom: 3pt; border-bottom-width: 1.25pt; }
        .slip .facts { margin-bottom: 3pt; }
        .slip .dense td { padding-top: 3pt; padding-bottom: 3pt; }
        .slip .signatures { margin-top: 6pt; }
        .slip .signatures .space { height: 28pt; }
        .take td { border: 0; border-top: 1pt solid #0e3a39; font-size: 11pt; font-weight: bold; }
    </style>
@endsection

@section('content')
    @foreach ($payslips as $payslip)
        @php
            $worker = $payslip->worker;
            [$earnings, $deductions] = $payslip->lines->partition(fn ($line): bool => $line->kind->isEarning());
            $days = $payslip->attendances->sortBy('work_date');
            $overtime = $payslip->overtime->sortBy('assignment.work_date');
        @endphp
        <div @class(['slip', 'cut' => ! $loop->last])>
            <table class="masthead">
                <tr>
                    <td class="brand">{{ $company->name() ?: 'CONNEXIS' }}@if ($company->address() !== '')<div class="advice" style="font-size: 8.5pt; font-weight: normal">{{ $company->address() }}</div>@endif</td>
                    <td class="meta"><b style="font-size: 11pt; color: #14201f">Slip upah</b> {{ $period->label() }}</td>
                </tr>
            </table>
            <table class="facts">
                <tr>
                    <td><b>{{ $worker->name }}</b><br><span class="label">{{ $worker->code }}, {{ $worker->position->name }}, {{ $worker->class->label() }}</span></td>
                    <td>{{ $project->name }}<br><span class="label">{{ $period->number }}</span></td>
                </tr>
            </table>
            @if ($days->isNotEmpty())
                <p style="margin-bottom: 2pt"><span class="label">Kehadiran</span> {{ $days->map(fn ($day): string => $day->work_date->translatedFormat('D j M').($day->status->isAtWork() && (float) $day->day_fraction === 1.0 ? '' : ' ('.Str::lower($day->status->label()).')'))->implode(', ') }}</p>
            @endif
            @if ($overtime->isNotEmpty())
                <p style="margin-bottom: 2pt"><span class="label">Lembur</span> {{ $overtime->map(fn ($entry): string => $entry->assignment->work_date->translatedFormat('D j M').' ('.ClockTime::duration($entry->minutes).')')->implode(', ') }}</p>
            @endif
            <table class="dense fixed">
                <thead><tr><th>Keterangan</th><th style="width: 42%">Hitungan</th><th style="width: 20%" class="number">Jumlah</th></tr></thead>
                <tbody>
                    @foreach ($earnings as $line)
                        <tr><td>{{ $line->description }}@if ($line->position && $line->position_id !== $worker->position_id), {{ $line->position->name }}@endif</td><td>{{ $line->calculation() }}</td><td class="number">{{ $rupiah($line->amount) }}</td></tr>
                    @endforeach
                    @if ($earnings->count() > 1)
                        <tr><td colspan="2"><b>Jumlah pendapatan</b></td><td class="number"><b>{{ $rupiah($payslip->earnings()) }}</b></td></tr>
                    @endif
                    @foreach ($deductions as $line)
                        <tr><td>{{ $line->description }}</td><td>Potongan</td><td class="number">{{ $rupiah(BigDecimal::of($line->amount)->negated()) }}</td></tr>
                    @endforeach
                    @if ((float) $payslip->cash_advance_before > 0)
                        <tr><td>Potongan kasbon</td><td>Sisa {{ $rupiah($payslip->cash_advance_before) }} menjadi {{ $rupiah($payslip->cashAdvanceAfter()) }}</td><td class="number">{{ $rupiah(BigDecimal::of($payslip->cash_advance_deduction)->negated()) }}</td></tr>
                    @endif
                    <tr class="take"><td colspan="2">Diterima</td><td class="number">{{ $rupiah($payslip->net_pay) }}</td></tr>
                </tbody>
            </table>
            <p class="advice" style="margin: 0">Terbilang: {{ IndonesianNumber::rupiahInWords($payslip->net_pay) }}</p>
            <table class="signatures">
                <tr>
                    <td style="width: 50%">Dibayar oleh<div class="space"></div>{{ $payslip->payer->name ?? '........................................' }}</td>
                    <td style="width: 50%">Diterima oleh{{ $payslip->paid_on ? ', '.$payslip->paid_on->translatedFormat('j F Y') : '' }}<div class="space"></div>{{ $worker->name }}</td>
                </tr>
            </table>
        </div>
    @endforeach
@endsection
