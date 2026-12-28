@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\CashAdvanceStatus;

    $worker = $advance->worker;
    $canCancelRepayment = $canRepay && $repayments->contains(fn ($repayment) => $repayment->payslip_id === null && $repayment->cancelled_at === null);
@endphp

<div>
    <x-page-head :title="'Kasbon '.$worker->name" :back="route('workforce.cash-advances.index', $project)" back-label="Kasbon">
        <x-slot:intro>{{ $advance->purpose }}</x-slot:intro>
        @if ($canPrint || $canEdit || $canPay || $canRepay)
            <x-slot:actions>
                @if ($canPrint)
                    <a href="{{ route('workforce.cash-advances.pdf', [$project, $advance]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak tanda terima</a>
                @endif
                @if ($canEdit)
                    <a href="{{ route('workforce.cash-advances.edit', [$project, $advance]) }}" class="btn btn-main">Ubah dan ajukan lagi</a>
                @elseif ($canPay)
                    <button type="button" class="btn btn-main" x-on:click="$dispatch('open-dialog', { name: 'pay' })">Catat sudah dibayar</button>
                @elseif ($canRepay && ! $advance->isSettled())
                    <button type="button" class="btn" x-on:click="$dispatch('open-dialog', { name: 'repay' })">Catat pengembalian tunai</button>
                @endif
            </x-slot:actions>
        @endif
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach (array_filter([
            'Nomor' => $advance->number,
            'Jumlah' => IndonesianNumber::rupiah($advance->amount),
            'Sisa' => $advance->status === CashAdvanceStatus::Paid ? IndonesianNumber::rupiah($advance->outstanding()) : null,
            'Diajukan' => $advance->requested_on->translatedFormat('j M Y').', '.$advance->author->name,
            'Jadwal bayar' => $advance->paid_on === null ? $advance->pay_on->translatedFormat('l, j M Y') : null,
            'Dibayar' => $advance->paid_on === null ? null : $advance->paid_on->translatedFormat('j M Y').', '.$advance->payer?->name,
        ]) as $label => $value)
            <div class="min-w-0">
                <dt class="text-sm text-muted">{{ $label }}</dt>
                <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
            </div>
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$advance->statusTone()">{{ $advance->statusLabel() }}</x-tag></dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid min-w-0 gap-5">
            <x-panel title="Pembayaran kembali">
                @if ($repayments->isEmpty())
                    <x-empty title="{{ $advance->status === CashAdvanceStatus::Paid ? 'Belum ada potongan' : 'Belum dibayar' }}">
                        {{ $advance->status === CashAdvanceStatus::Paid
                            ? 'Potongannya dihitung sendiri di upah mingguan berikutnya.'
                            : 'Potongan mulai dihitung setelah uangnya diterima pekerja.' }}
                    </x-empty>
                @else
                    <table class="data-table">
                        <thead><tr><th>Asal</th><th>Tanggal</th><th class="text-right!">Jumlah</th>@if ($canCancelRepayment)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($repayments as $repayment)
                                @php($period = $repayment->payslip?->period)
                                <tr wire:key="repayment-{{ $repayment->id }}">
                                    <td>
                                        @if ($period === null)
                                            <span style="font-weight: 600">Pengembalian tunai</span>
                                        @elseif ($canOpenPayroll($period->project))
                                            <a href="{{ route('workforce.payroll.payslip', [$period->project, $period, $worker]) }}" class="link">Potongan upah {{ $period->label() }}</a>
                                        @else
                                            <span style="font-weight: 600">Potongan upah di proyek lain</span>
                                        @endif
                                        @if ($repayment->note)
                                            <span class="block text-sm break-words text-muted">{{ $repayment->note }}</span>
                                        @endif
                                        @if ($repayment->cancelled_at)
                                            <x-tag class="mt-1">Dibatalkan</x-tag>
                                        @elseif ($period !== null && $period->status !== App\Modules\Workforce\PayrollStatus::Approved)
                                            <x-tag tone="wait" class="mt-1">Upahnya menunggu persetujuan</x-tag>
                                        @endif
                                    </td>
                                    <td data-label="Tanggal" class="whitespace-nowrap">{{ $repayment->repaid_on->translatedFormat('j M Y') }}</td>
                                    <td data-label="Jumlah" @class(['whitespace-nowrap desk:text-right', 'text-muted line-through' => $repayment->cancelled_at])>{{ IndonesianNumber::rupiah($repayment->amount) }}</td>
                                    @if ($canCancelRepayment)
                                        <td class="row-actions">
                                            @if ($period === null && $repayment->cancelled_at === null)
                                                <span class="flex justify-end max-desk:*:flex-1"><button type="button" class="btn btn-small" wire:click="askToCancelRepayment({{ $repayment->id }})">Batalkan</button></span>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="flex justify-between gap-4 border-t border-line-soft bg-[#f7f9f9] px-[18px] py-3" style="font-weight: 640"><span>Sisa kasbon</span><span>{{ IndonesianNumber::rupiah($advance->outstanding()) }}</span></p>
                @endif
            </x-panel>

            <p class="flex flex-wrap gap-x-5 gap-y-2">
                @if ($canOpenWorkers)
                    <a href="{{ route('workforce.workers.show', $worker) }}" class="link">Buka data {{ $worker->name }}</a>
                @endif
                @if ($canCancel)
                    <button type="button" class="link" x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan kasbon ini</button>
                @endif
            </p>
        </div>

        <div class="grid min-w-0 gap-5">
            <livewire:approvals::approval-panel :subject="$advance" />
            <livewire:documents::attachment-panel :subject="$advance" />
        </div>
    </div>

    @if ($canPay)
        <x-dialog name="pay" title="Catat sudah dibayar">
            <form novalidate wire:submit="pay">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">{{ IndonesianNumber::rupiah($advance->amount) }} sudah diterima {{ $worker->name }}. Tanda terimanya bisa dilampirkan sesudah ini.</p>
                    <x-date-input label="Tanggal pembayaran" name="paid_on" wire:model="paid_on" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="pay">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canRepay)
        <x-dialog name="repay" title="Pengembalian tunai">
            <form novalidate wire:submit="repay">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Untuk pekerja yang mengembalikan uangnya langsung, tanpa menunggu potongan upah. Sisanya {{ IndonesianNumber::rupiah($advance->outstanding()) }}.</p>
                    <div class="grid gap-4 desk:grid-cols-2">
                        <x-input label="Jumlah" name="repaid_amount" wire:model="repaid_amount" inputmode="numeric" maxlength="16" placeholder="100.000" />
                        <x-date-input label="Tanggal" name="repaid_on" wire:model="repaid_on" />
                    </div>
                    <x-input label="Keterangan" name="repaid_note" wire:model="repaid_note" maxlength="200" placeholder="Diterima Bu Sari di kantor" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="repay">Simpan</button>
                </footer>
            </form>
        </x-dialog>

        <x-dialog name="cancel-repayment" title="Batalkan pengembalian ini?">
            <form novalidate wire:submit="cancelRepayment">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Sisa kasbon bertambah lagi. Catatannya tetap terlihat dengan tanda dibatalkan.</p>
                    <x-input label="Alasan" name="repayment_reason" wire:model="repayment_reason" maxlength="300" placeholder="Salah orang" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancelRepayment">Batalkan pengembalian</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan kasbon ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">{{ $advance->status === CashAdvanceStatus::Paid ? 'Hanya untuk pembayaran yang salah catat. Bila uangnya sudah diterima lalu dikembalikan, pakai pengembalian tunai.' : 'Catatannya tetap tersimpan dan bisa dibaca.' }}</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Pekerja tidak jadi mengambil" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan kasbon</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
