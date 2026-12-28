@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\ClockTime;
    use App\Modules\Workforce\PayrollStatus;
    use App\Modules\Workforce\PayslipLineKind;
    use Brick\Math\BigDecimal;

    $status = $period->status;
    $payslips = $sheet->payslips;
    $hasOther = ! $sheet->otherDeductions()->isZero() || $payslips->contains(fn ($payslip) => (float) $payslip->other_earnings > 0);
    $isPaying = $unpaid !== null;
@endphp

<div>
    <x-page-head :title="'Upah '.$period->label()" :back="route('workforce.payroll.index', $project)" back-label="Upah mingguan">
        @if ($status->isEditable())
            <x-slot:intro>Angkanya mengikuti absensi, lembur, dan kasbon sampai Anda mengajukannya.</x-slot:intro>
        @endif
        @if ($canPrint)
            <x-slot:actions>
                <a href="{{ route('workforce.payroll.payslips.pdf', [$project, $period]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak semua slip</a>
                <a href="{{ route('workforce.payroll.receipt', [$project, $period]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak tanda terima</a>
            </x-slot:actions>
        @elseif ($canChange && $payslips->isNotEmpty())
            <x-slot:actions>
                <button type="button" class="btn btn-main" wire:click="submitForApproval('{{ $sheet->fingerprint() }}')" wire:loading.attr="disabled" wire:target="submitForApproval" @disabled(! $isOver || $sheet->problems !== [])>Ajukan persetujuan</button>
            </x-slot:actions>
        @endif
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Nomor' => $period->number,
            'Jadwal bayar' => $period->pay_on->translatedFormat('l, j M Y'),
            'Pekerja' => $payslips->count().' orang',
            'Diterima pekerja' => IndonesianNumber::rupiah($sheet->netPay()),
        ] as $label => $value)
            <div class="min-w-0">
                <dt class="text-sm text-muted">{{ $label }}</dt>
                <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
            </div>
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$period->statusTone()">{{ $period->statusLabel() }}</x-tag></dd>
        </div>
    </dl>

    @if ($checks !== null && (array_filter($checks) !== [] || $sheet->problems !== [] || ! $isOver))
        <section class="panel mb-5" aria-labelledby="checks-title">
            <header class="panel-head"><h2 id="checks-title">Periksa sebelum mengajukan</h2></header>
            <ul class="rows">
                @foreach ($sheet->problems as $workerId => $problem)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <span class="min-w-0"><b style="font-weight: 640">{{ $payslips[$workerId]->worker->name }}</b>: {{ $problem }}.</span>
                        <a href="{{ str_starts_with($problem, 'Tarif') && $canSeeAttendance ? route('workforce.workers.show', $workerId) : route('workforce.payroll.payslip', [$project, $period, $workerId]) }}" class="link shrink-0">{{ str_starts_with($problem, 'Tarif') ? 'Isi tarif' : 'Buka slip' }}</a>
                    </li>
                @endforeach
                @if (! $isOver)
                    <li>Periode ini belum selesai. Upahnya bisa diajukan mulai {{ $period->ends_on->translatedFormat('l, j F Y') }}.</li>
                @endif
                @if ($checks['blank'] > 0)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <span class="min-w-0">{{ $checks['blank'] }} absensi pada hari kerja belum diisi. Yang kosong tidak dibayar.</span>
                        @if ($canSeeAttendance)
                            <a href="{{ route('workforce.attendance.day', [$project, $checks['blank_on']->toDateString()]) }}" class="link shrink-0">Buka absensi {{ $checks['blank_on']->translatedFormat('j M') }}</a>
                        @endif
                    </li>
                @endif
                @if ($checks['corrections'] > 0)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <span class="min-w-0">{{ $checks['corrections'] }} koreksi absensi masih menunggu persetujuan.</span>
                        @if ($canSeeAttendance)
                            <a href="{{ route('workforce.attendance.index', $project) }}" class="link shrink-0">Buka absensi</a>
                        @endif
                    </li>
                @endif
                @if ($checks['overtime'] > 0)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <span class="min-w-0">{{ $checks['overtime'] }} lembur belum selesai diurus, jadi jamnya belum dihitung.</span>
                        @if ($canSeeOvertime)
                            <a href="{{ route('workforce.overtime.index', $project) }}" class="link shrink-0">Buka lembur</a>
                        @endif
                    </li>
                @endif
            </ul>
            @if (array_filter($checks) !== [])
                <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">Yang baru lengkap setelah upah ini disetujui ikut dibayar di periode berikutnya.</p>
            @endif
        </section>
    @endif

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,2.4fr)_minmax(0,1fr)]">
        <div class="grid min-w-0 gap-5">
            <x-panel title="Pekerja">
                @if ($payslips->isEmpty())
                    <x-empty title="Belum ada yang bisa dibayar">Tidak ada kehadiran atau lembur yang belum dibayar di periode ini.</x-empty>
                @else
                    <form novalidate wire:submit="pay" @if ($canPay) x-data="{
                        amounts: @js($unpaid->payslips->mapWithKeys(fn ($payslip) => [$payslip->id => (float) $payslip->net_pay])),
                        total() { return $wire.selected.reduce((sum, id) => sum + (this.amounts[id] ?? 0), 0) },
                    }" @endif>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Pekerja</th><th class="text-right!">Kehadiran</th><th class="text-right!">Lembur</th>
                                    @if ($hasOther)<th class="text-right!">Lain-lain</th>@endif
                                    <th class="text-right!">Kasbon</th><th class="text-right!">Diterima</th>
                                    @if ($isPaying)<th>Pembayaran</th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($payslips as $workerId => $payslip)
                                    @php
                                        $days = $payslip->lines->filter(fn ($line) => $line->kind->countsDays())->sum('quantity');
                                        $holidayHours = $payslip->lines->filter(fn ($line) => $line->kind === PayslipLineKind::Holiday)->sum('quantity');
                                        $overtimeHours = $payslip->lines->filter(fn ($line) => $line->kind === PayslipLineKind::Overtime)->sum('quantity');
                                        $other = BigDecimal::of($payslip->other_earnings)->minus($payslip->other_deductions);
                                    @endphp
                                    <tr wire:key="payslip-{{ $workerId }}">
                                        <td>
                                            <a href="{{ route('workforce.payroll.payslip', [$project, $period, $workerId]) }}" class="link">{{ $payslip->worker->name }}</a>
                                            <span class="block text-sm text-muted">{{ $payslip->worker->position->name }}</span>
                                        </td>
                                        <td data-label="Kehadiran" class="desk:text-right"><span><span class="whitespace-nowrap">{{ IndonesianNumber::rupiah($payslip->attendance_earnings) }}</span><span class="block text-sm text-muted">{{ implode(', ', array_filter([$days > 0 ? IndonesianNumber::format($days, 2).' hari' : null, $holidayHours > 0 ? IndonesianNumber::format($holidayHours, 2).' jam hari libur' : null])) }}</span></span></td>
                                        <td data-label="Lembur" @class(['desk:text-right', 'text-muted max-desk:hidden!' => $overtimeHours <= 0])>
                                            @if ($overtimeHours > 0)
                                                <span><span class="whitespace-nowrap">{{ IndonesianNumber::rupiah($payslip->overtime_earnings) }}</span><span class="block text-sm whitespace-nowrap text-muted">{{ ClockTime::duration((int) round($overtimeHours * 60)) }}</span></span>
                                            @else
                                                0
                                            @endif
                                        </td>
                                        @if ($hasOther)
                                            <td data-label="Lain-lain" @class(['whitespace-nowrap desk:text-right', 'text-muted max-desk:hidden!' => $other->isZero()])>{{ $other->isZero() ? '0' : IndonesianNumber::rupiah($other) }}</td>
                                        @endif
                                        <td data-label="Kasbon" @class(['desk:text-right', 'text-muted max-desk:hidden!' => (float) $payslip->cash_advance_before <= 0])>
                                            @if ((float) $payslip->cash_advance_before > 0)
                                                <span><span class="whitespace-nowrap">{{ IndonesianNumber::rupiah(BigDecimal::of($payslip->cash_advance_deduction)->negated()) }}</span><span class="block text-sm whitespace-nowrap text-muted">{{ $payslip->cashAdvanceAfter()->isZero() ? 'Lunas' : 'Sisa '.IndonesianNumber::rupiah($payslip->cashAdvanceAfter()) }}</span></span>
                                            @else
                                                0
                                            @endif
                                        </td>
                                        <td data-label="Diterima" class="whitespace-nowrap desk:text-right" style="font-weight: 680">{{ IndonesianNumber::rupiah($payslip->net_pay) }}</td>
                                        @if ($isPaying)
                                            <td data-label="Pembayaran">
                                                @if ($payslip->paid_on)
                                                    <span class="text-sm whitespace-nowrap text-good" style="font-weight: 600">Dibayar {{ $payslip->paid_on->translatedFormat('j M') }}</span>
                                                @elseif ($canPay)
                                                    <label class="flex min-h-8 items-center gap-2 text-sm"><input type="checkbox" class="check" value="{{ $payslip->id }}" wire:model="selected" aria-label="Bayar upah {{ $payslip->worker->name }}"> Bayar</label>
                                                @else
                                                    <span class="text-sm text-muted">Belum</span>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        <dl class="grid gap-1.5 border-t border-line-soft bg-[#f7f9f9] px-[18px] py-3.5">
                            <div class="flex justify-between gap-4"><dt class="text-muted">Jumlah pendapatan</dt><dd>{{ IndonesianNumber::rupiah($sheet->earnings()) }}</dd></div>
                            @unless ($sheet->otherDeductions()->isZero())
                                <div class="flex justify-between gap-4"><dt class="text-muted">Potongan lain</dt><dd>{{ IndonesianNumber::rupiah($sheet->otherDeductions()->negated()) }}</dd></div>
                            @endunless
                            <div class="flex justify-between gap-4"><dt class="text-muted">Potongan kasbon</dt><dd>{{ IndonesianNumber::rupiah($sheet->cashAdvances()->negated()) }}</dd></div>
                            <div class="flex justify-between gap-4" style="font-weight: 680"><dt>Diterima pekerja</dt><dd>{{ IndonesianNumber::rupiah($sheet->netPay()) }}</dd></div>
                        </dl>

                        @if ($canPay)
                            <div class="grid items-end gap-3 border-t border-line-soft px-[18px] py-3.5 desk:grid-cols-[1fr_180px_auto]">
                                <p class="flex items-baseline justify-between gap-3 desk:block">
                                    <span class="text-sm text-muted">Uang yang disiapkan</span>
                                    <span class="block text-lg" style="font-weight: 680" x-text="'Rp' + total().toLocaleString('id-ID')">{{ IndonesianNumber::rupiah($unpaid->netPay()) }}</span>
                                </p>
                                <x-date-input label="Tanggal pembayaran" name="paid_on" wire:model="paid_on" bare />
                                <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="pay" x-bind:disabled="$wire.selected.length === 0">Catat sudah dibayar</button>
                                @foreach (['selected', 'paid_on'] as $field)
                                    @error($field)
                                        <p class="text-sm text-bad desk:col-span-3" style="font-weight: 560" @if ($field === 'paid_on') id="paid_on-note" @endif>{{ $message }}</p>
                                    @enderror
                                @endforeach
                            </div>
                        @endif
                    </form>
                @endif
            </x-panel>

            @if ($others->isNotEmpty())
                <x-panel title="Pekerja lain">
                    <form novalidate wire:submit="openWorker" class="grid items-end gap-3 px-[18px] py-3.5 desk:grid-cols-[minmax(0,1fr)_auto]">
                        <x-select label="Untuk tambahan upah orang yang tidak ada di daftar" name="other_worker_id" wire:model="other_worker_id">
                            <option value="">Pilih pekerja</option>
                            @foreach ($others as $member)
                                <option value="{{ $member->worker_id }}">{{ $member->worker->name }}</option>
                            @endforeach
                        </x-select>
                        <button type="submit" class="btn">Buka slipnya</button>
                    </form>
                </x-panel>
            @endif

            @if ($canCancel)
                <p><button type="button" class="link" x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan periode ini</button></p>
            @endif
        </div>

        <div class="grid min-w-0 gap-5">
            <livewire:approvals::approval-panel :subject="$period" />
            <livewire:documents::attachment-panel :subject="$period" />
        </div>
    </div>

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan periode upah ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">{{ $status === PayrollStatus::Approved ? 'Biaya proyek dibatalkan, potongan kasbon dikembalikan, dan minggu ini bisa dihitung lagi dari awal. Slip lamanya tetap bisa dibaca.' : 'Minggu ini bisa dihitung lagi kapan saja.' }}</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Tarif harian salah" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan periode</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
