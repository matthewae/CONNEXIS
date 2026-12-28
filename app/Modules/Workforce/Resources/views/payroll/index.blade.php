@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\PayrollStatus;
    use App\Modules\Workforce\Reports\PayrollReport;
@endphp

<div>
    <x-page-head title="Upah mingguan">
        <x-slot:intro>Upah dihitung dari absensi dan jam lembur, lalu dikurangi kasbon. Setelah disetujui, upahnya menjadi biaya proyek dan siap dibayar.</x-slot:intro>
        @if ($canPrint)
            <x-slot:actions><a href="{{ route('projects.reports.index', [$project, 'laporan' => PayrollReport::KEY]) }}" class="btn"><x-icon name="print" /> Cetak atau Excel</a></x-slot:actions>
        @endif
    </x-page-head>

    <div class="grid gap-5">
        @if ($weeks->isNotEmpty())
            <x-panel title="Belum dibuat">
                <ul class="rows">
                    @foreach ($weeks as $week)
                        <li wire:key="week-{{ $week['from']->toDateString() }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5">
                            <div class="min-w-0">
                                <p style="font-weight: 600">{{ $week['from']->translatedFormat('j M') }} sampai {{ $week['until']->translatedFormat('j M Y') }}</p>
                                <p class="text-sm text-muted">{{ $week['workers'] }} pekerja punya absensi{{ $week['until']->isFuture() ? ', minggu ini belum selesai' : '' }}</p>
                            </div>
                            @if ($canManage)
                                <button type="button" @class(['btn btn-small max-desk:w-full', 'btn-main' => $loop->last && ! $week['until']->isFuture()]) wire:click="open('{{ $week['from']->toDateString() }}')" wire:loading.attr="disabled" wire:target="open">Hitung upah</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-panel>
        @endif

        <x-panel title="Periode upah">
            @if ($periods->isEmpty())
                <x-empty title="Belum ada periode upah">
                    {{ $weeks->isEmpty() ? 'Isi absensinya dulu. Minggu yang sudah ada absensinya akan tampil di sini.' : ($canManage ? 'Mulai dari minggu yang paling lama di atas.' : 'Petugas tenaga kerja yang membuatnya.') }}
                </x-empty>
            @else
                <table class="data-table">
                    <thead><tr><th>Periode</th><th>Dibayar</th><th class="text-right!">Pekerja</th><th class="text-right!">Potongan kasbon</th><th class="text-right!">Diterima pekerja</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($periods as $period)
                            <tr wire:key="period-{{ $period->id }}">
                                <td>
                                    <a href="{{ route('workforce.payroll.show', [$project, $period]) }}" class="link">{{ $period->label() }}</a>
                                    <span class="block text-sm text-muted">{{ $period->number }}</span>
                                </td>
                                <td data-label="Dibayar" class="whitespace-nowrap">{{ $period->pay_on->translatedFormat('l, j M') }}</td>
                                @if ($period->payslips_count === 0)
                                    <td colspan="3" class="text-muted desk:text-right">{{ $period->status === PayrollStatus::Cancelled ? 'Dibatalkan sebelum diajukan' : 'Dihitung saat dibuka' }}</td>
                                @else
                                    <td data-label="Pekerja" class="desk:text-right">{{ $period->payslips_count }}</td>
                                    <td data-label="Potongan kasbon" class="whitespace-nowrap desk:text-right">{{ IndonesianNumber::rupiah((string) $period->cash_advance_total) }}</td>
                                    <td data-label="Diterima pekerja" class="whitespace-nowrap desk:text-right" style="font-weight: 640">{{ IndonesianNumber::rupiah((string) $period->net_total) }}</td>
                                @endif
                                <td data-label="Status">
                                    <span><x-tag :tone="$period->statusTone()">{{ $period->statusLabel() }}</x-tag>@if ($period->unpaidCount() > 0 && $period->unpaidCount() < $period->payslips_count)<span class="mt-0.5 block text-sm text-muted">{{ $period->payslips_count - $period->unpaidCount() }} dari {{ $period->payslips_count }} sudah dibayar</span>@endif</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $periods->links() }}
            @endif
        </x-panel>
    </div>
</div>
