@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\AdjustmentKind;
    use App\Modules\Workforce\CashAdvanceStatus;
    use App\Modules\Workforce\ClockTime;
    use App\Modules\Workforce\PayrollStatus;
    use App\Modules\Workforce\PayslipLineKind;
    use Brick\Math\BigDecimal;

    $lines = $payslip?->lines ?? collect();
    [$earnings, $deductions] = $lines->partition(fn ($line) => $line->kind->isEarning());
    $usesHours = $lines->contains(fn ($line) => $line->kind->countsHours());
    $owes = $payslip !== null && (float) $payslip->cash_advance_before > 0;
    $limit = $adjustments->firstWhere('kind', AdjustmentKind::CashAdvance);
@endphp

<div>
    <x-page-head :title="'Slip upah '.$worker->name" :back="route('workforce.payroll.show', [$project, $period])" :back-label="'Upah '.$period->label()">
        <x-slot:intro>{{ $worker->code }}, {{ $worker->position->name }}, {{ $worker->class->label() }}</x-slot:intro>
        @if ($canPrint || $previous || $next)
            <x-slot:actions>
                @if ($canPrint)
                    <a href="{{ route('workforce.payroll.payslip.pdf', [$project, $period, $worker]) }}" target="_blank" rel="noopener" class="btn max-desk:basis-full!"><x-icon name="print" /> Cetak slip</a>
                @endif
                @foreach (['left' => $previous, 'right' => $next] as $icon => $other)
                    @if ($other)
                        <a href="{{ route('workforce.payroll.payslip', [$project, $period, $other]) }}" class="btn min-w-0" aria-label="{{ $icon === 'left' ? 'Slip sebelumnya' : 'Slip berikutnya' }}, {{ $other->name }}">
                            @if ($icon === 'left')<x-icon name="left" />@endif<span class="truncate">{{ $other->name }}</span>@if ($icon === 'right')<x-icon name="right" />@endif
                        </a>
                    @endif
                @endforeach
            </x-slot:actions>
        @endif
    </x-page-head>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div class="grid min-w-0 gap-5">
            <x-panel title="Perhitungan">
                <x-slot:aside>
                    @if ($period->status !== PayrollStatus::Approved)
                        <x-tag :tone="$period->statusTone()">{{ $period->statusLabel() }}</x-tag>
                    @elseif ($payslip?->paid_on)
                        <x-tag tone="good">Dibayar {{ $payslip->paid_on->translatedFormat('j M Y') }}</x-tag>
                    @else
                        <x-tag tone="wait">Siap dibayar</x-tag>
                    @endif
                </x-slot:aside>

                @if ($problem)
                    <p class="border-b border-line-soft bg-bad-wash px-[18px] py-3 text-sm text-bad-ink" style="font-weight: 560" role="status">{{ $problem }}. Upah periode ini belum bisa diajukan.</p>
                @endif

                @if ($payslip === null)
                    <x-empty title="Belum ada upah">Pekerja ini tidak punya kehadiran atau lembur yang belum dibayar di periode ini.</x-empty>
                @else
                    @foreach (array_filter(['Pendapatan' => $earnings, 'Potongan' => $deductions], fn ($group) => $group->isNotEmpty()) as $heading => $group)
                        <h3 class="px-[18px] pt-4 pb-1 text-sm text-muted" style="font-weight: 600">{{ $heading }}</h3>
                        <ul class="rows">
                            @foreach ($group as $line)
                                <li class="flex items-baseline justify-between gap-4 py-2!">
                                    <span class="min-w-0">
                                        <span class="block break-words">{{ $line->description }}@if ($line->position && $line->position_id !== $worker->position_id), {{ $line->position->name }}@endif</span>
                                        <span class="block text-sm text-muted">{{ $line->calculation() ?: match ($line->kind) {
                                            PayslipLineKind::Addition => AdjustmentKind::Addition->label(),
                                            PayslipLineKind::Overpayment => AdjustmentKind::Overpayment->label(),
                                            default => AdjustmentKind::Deduction->label(),
                                        } }}</span>
                                    </span>
                                    <span class="shrink-0">{{ IndonesianNumber::rupiah($line->kind->isEarning() ? $line->amount : BigDecimal::of($line->amount)->negated()) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($heading === 'Pendapatan')
                            <p class="flex justify-between gap-4 border-y border-line-soft bg-[#f7f9f9] px-[18px] py-2.5" style="font-weight: 600"><span>Jumlah pendapatan</span><span>{{ IndonesianNumber::rupiah($payslip->earnings()) }}</span></p>
                        @endif
                    @endforeach

                    @if ($owes)
                        <h3 class="px-[18px] pt-4 pb-1 text-sm text-muted" style="font-weight: 600">Kasbon</h3>
                        <dl class="grid gap-1.5 px-[18px] pb-3.5">
                            <div class="flex justify-between gap-4"><dt>Sisa sebelum upah ini</dt><dd>{{ IndonesianNumber::rupiah($payslip->cash_advance_before) }}</dd></div>
                            <div class="flex justify-between gap-4 text-sm text-muted"><dt>Batas potongan, {{ IndonesianNumber::format($payslip->cash_advance_cap) }}% dari pendapatan</dt><dd>{{ IndonesianNumber::rupiah($payslip->earnings()->multipliedBy($payslip->cash_advance_cap)->dividedBy(100, 0, Brick\Math\RoundingMode::Down)) }}</dd></div>
                            @if ($limit)
                                <div class="flex justify-between gap-4 text-sm text-muted"><dt>Dibatasi minggu ini: {{ $limit->note }}</dt><dd>{{ IndonesianNumber::rupiah($limit->amount) }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-4" style="font-weight: 600"><dt>Dipotong</dt><dd>{{ IndonesianNumber::rupiah(BigDecimal::of($payslip->cash_advance_deduction)->negated()) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt>Dibawa ke periode berikutnya</dt><dd>{{ IndonesianNumber::rupiah($payslip->cashAdvanceAfter()) }}</dd></div>
                        </dl>
                        @if ($payslip->repayments->isNotEmpty())
                            <p class="border-t border-line-soft px-[18px] py-2.5 text-sm text-muted">Dipotong dari
                                @foreach ($payslip->repayments as $repayment)
                                    @if ($canOpenAdvance($repayment->cashAdvance->project_id))<a href="{{ route('workforce.cash-advances.show', [$project, $repayment->cashAdvance]) }}" class="link">{{ $repayment->cashAdvance->number }}</a>@else kasbon di proyek lain @endif{{ $payslip->repayments->count() > 1 ? ' sebesar '.IndonesianNumber::rupiah($repayment->amount) : '' }}{{ $loop->last ? '.' : ', ' }}
                                @endforeach
                            </p>
                        @endif
                    @endif

                    <p class="flex items-baseline justify-between gap-4 border-t border-line bg-petrol-50 px-[18px] py-4"><span style="font-weight: 640">Diterima {{ $worker->name }}</span><span class="text-xl" style="font-weight: 700">{{ IndonesianNumber::rupiah($payslip->net_pay) }}</span></p>
                @endif
            </x-panel>

            @if ($days->isNotEmpty())
                <x-panel title="Hari yang dibayar">
                    <table class="data-table">
                        <thead><tr><th>Tanggal</th><th>Kehadiran</th><th class="text-right!">Lembur</th></tr></thead>
                        <tbody>
                            @foreach ($days as $date => $day)
                                <tr wire:key="day-{{ $date }}">
                                    <td>
                                        @if ($canOpenWorkers)
                                            <a href="{{ route('workforce.attendance.day', [$project, $date]) }}" class="link">{{ $day['date']->translatedFormat('l, j M Y') }}</a>
                                        @else
                                            {{ $day['date']->translatedFormat('l, j M Y') }}
                                        @endif
                                        @if ($day['holiday'])<span class="block text-sm text-muted">{{ $day['holiday'] }}</span>@endif
                                    </td>
                                    <td data-label="Kehadiran">{{ $day['status'] ?? 'Sudah dibayar sebelumnya' }}</td>
                                    <td data-label="Lembur" class="desk:text-right">{{ $day['minutes'] > 0 ? ClockTime::duration($day['minutes']) : 'Tidak ada' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-panel>
            @endif
        </div>

        <div class="grid min-w-0 gap-5">
            @if ($canChange || $adjustments->isNotEmpty())
                <x-panel title="Penyesuaian">
                    @if ($adjustments->isNotEmpty())
                        <ul class="rows">
                            @foreach ($adjustments as $adjustment)
                                <li wire:key="adjustment-{{ $adjustment->id }}" class="flex items-start justify-between gap-3">
                                    <span class="min-w-0"><span class="block break-words" style="font-weight: 600">{{ $adjustment->note }}</span><span class="block text-sm text-muted">{{ $adjustment->kind->label() }}, {{ IndonesianNumber::rupiah($adjustment->amount) }}</span></span>
                                    @if ($canChange)
                                        <button type="button" class="btn btn-small" wire:click="removeAdjustment({{ $adjustment->id }})" wire:loading.attr="disabled" aria-label="Hapus {{ $adjustment->note }}">Hapus</button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($canChange)
                        <form novalidate wire:submit="adjust" @class(['grid gap-4 p-[18px]', 'border-t border-line-soft' => $adjustments->isNotEmpty()]) x-data="{ hints: @js(collect($kinds)->mapWithKeys(fn ($option) => [$option->value => $option->hint()])) }">
                            <x-field label="Jenis" name="kind" bare>
                                <select id="kind" class="control" wire:model="kind" aria-describedby="kind-note">
                                    @foreach ($kinds as $option)
                                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                                    @endforeach
                                </select>
                                <p id="kind-note" class="text-sm text-muted" x-text="hints[$wire.kind]">{{ AdjustmentKind::Addition->hint() }}</p>
                            </x-field>
                            <x-input label="Jumlah" name="amount" wire:model="amount" inputmode="numeric" maxlength="16" placeholder="50.000" />
                            <x-input label="Keterangan" name="note" wire:model="note" maxlength="200" placeholder="Uang makan lembur Jumat" />
                            <button type="submit" class="btn btn-main justify-self-start max-desk:w-full" wire:loading.attr="disabled" wire:target="adjust">Tambahkan</button>
                        </form>
                    @endif
                </x-panel>
            @endif

            <x-panel title="Cara menghitung">
                <ul class="grid gap-2 px-[18px] py-4 text-sm">
                    <li>Kehadiran dibayar menurut tarif harian yang berlaku pada tanggalnya. Setengah hari dihitung 0,5.</li>
                    @if ($usesHours)
                        <li>Upah per jam = tarif harian x {{ $rules->workDays === 5 ? 21 : 25 }} / 173, menurut PP 35/2021 untuk {{ $rules->workDays }} hari kerja seminggu.</li>
                    @endif
                    <li>Kasbon yang paling lama dipotong lebih dulu, paling banyak {{ IndonesianNumber::format($payslip->cash_advance_cap ?? $rules->cashAdvanceCap) }}% dari pendapatan. Seluruh potongan tidak melewati {{ IndonesianNumber::format($rules->deductionLimit) }}%.</li>
                    <li>Setiap baris dibulatkan ke rupiah terdekat.</li>
                </ul>
            </x-panel>

            <p class="flex flex-wrap gap-x-5 gap-y-2">
                @if ($canOpenWorkers)
                    <a href="{{ route('workforce.workers.show', $worker) }}" class="link">Buka data {{ $worker->name }}</a>
                @endif
                @if ($canUndoPayment)
                    <button type="button" class="link" x-on:click="$dispatch('open-dialog', { name: 'undo' })">Batalkan catatan pembayaran</button>
                @endif
            </p>
        </div>
    </div>

    @if ($canUndoPayment)
        <x-dialog name="undo" title="Batalkan catatan pembayaran?">
            <form novalidate wire:submit="undoPayment({{ $payslip->id }})">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Untuk upah yang salah dicatat sudah dibayar. Perhitungannya tidak berubah.</p>
                    <x-input label="Alasan" name="undo_reason" wire:model="undo_reason" maxlength="300" placeholder="Pekerja belum datang mengambil" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="undoPayment">Batalkan catatan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
