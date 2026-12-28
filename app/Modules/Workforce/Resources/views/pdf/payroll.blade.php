{{-- One table for each week, because Dompdf needs far more time and memory for one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;

    $rupiah = fn ($value): string => (float) (string) $value === 0.0 ? '-' : IndonesianNumber::rupiah($value);
@endphp

@extends('pdf.report')

@section('report')
    <h2 class="item">Ringkasan</h2>
    <table class="dense fixed">
        <thead>
            <tr>
                <th>Minggu</th>
                <th style="width: 20%">Nomor</th>
                <th style="width: 7%" class="number">Pekerja</th>
                <th style="width: 11%" class="number">Pendapatan</th>
                <th style="width: 11%" class="number">Potongan lain</th>
                <th style="width: 10%" class="number">Kasbon</th>
                <th style="width: 11%" class="number">Diterima</th>
                <th style="width: 11%" class="number">Belum dibayar</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sheets as $sheet)
                @php($period = $sheet->payslips->first()->period)
                <tr>
                    <td>{{ $period->label() }}</td>
                    <td>{{ $period->number }}</td>
                    <td class="number">{{ $sheet->payslips->count() }}</td>
                    <td class="number">{{ $rupiah($sheet->earnings()) }}</td>
                    <td class="number">{{ $rupiah($sheet->otherDeductions()) }}</td>
                    <td class="number">{{ $rupiah($sheet->cashAdvances()) }}</td>
                    <td class="number">{{ $rupiah($sheet->netPay()) }}</td>
                    <td class="number">{{ $rupiah($sheet->unpaid()->netPay()) }}</td>
                </tr>
            @endforeach
            <tr class="sum">
                <td colspan="2">Jumlah</td>
                <td class="number">{{ $all->payslips->unique('worker_id')->count() }}</td>
                <td class="number">{{ $rupiah($all->earnings()) }}</td>
                <td class="number">{{ $rupiah($all->otherDeductions()) }}</td>
                <td class="number">{{ $rupiah($all->cashAdvances()) }}</td>
                <td class="number">{{ $rupiah($all->netPay()) }}</td>
                <td class="number">{{ $rupiah($all->unpaid()->netPay()) }}</td>
            </tr>
        </tbody>
    </table>

    @foreach ($sheets as $sheet)
        <h2 class="item">{{ $sheet->payslips->first()->period->label() }}</h2>
        @foreach ($sheet->payslips->chunk(60) as $payslips)
            <table class="dense fixed">
                <thead>
                    <tr>
                        <th style="width: 4%">No.</th>
                        <th>Nama</th>
                        <th style="width: 14%">Jabatan</th>
                        <th style="width: 11%" class="number">Kehadiran</th>
                        <th style="width: 10%" class="number">Lembur</th>
                        <th style="width: 10%" class="number">Tambahan</th>
                        <th style="width: 10%" class="number">Potongan lain</th>
                        <th style="width: 10%" class="number">Kasbon</th>
                        <th style="width: 11%" class="number">Diterima</th>
                        <th style="width: 9%" class="number">Dibayar</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payslips as $index => $payslip)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $payslip->worker->name }}</td>
                            <td>{{ $payslip->worker->position->name }}</td>
                            <td class="number">{{ $rupiah($payslip->attendance_earnings) }}</td>
                            <td class="number">{{ $rupiah($payslip->overtime_earnings) }}</td>
                            <td class="number">{{ $rupiah($payslip->other_earnings) }}</td>
                            <td class="number">{{ $rupiah($payslip->other_deductions) }}</td>
                            <td class="number">{{ $rupiah($payslip->cash_advance_deduction) }}</td>
                            <td class="number"><b>{{ $rupiah($payslip->net_pay) }}</b></td>
                            <td @class(['number', 'wait' => $payslip->paid_on === null])>{{ $payslip->paid_on?->translatedFormat('j M Y') ?? 'Belum' }}</td>
                        </tr>
                    @endforeach
                    @if ($loop->last)
                        <tr class="sum">
                            <td></td>
                            <td colspan="2">Jumlah</td>
                            @foreach (['attendance_earnings', 'overtime_earnings', 'other_earnings', 'other_deductions', 'cash_advance_deduction', 'net_pay'] as $column)
                                <td class="number">{{ $rupiah($sheet->total($column)) }}</td>
                            @endforeach
                            <td></td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endforeach
@endsection
