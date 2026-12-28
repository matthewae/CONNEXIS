@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Logistics\TransportStatus;

    $status = $order->status;
    $isCompleted = $status === TransportStatus::Completed;
    $hasRates = $canSeeRates && $status !== TransportStatus::Requested;
    $paymentState = $canSeeRates ? $order->paymentState() : null;
@endphp

<div>
    <x-page-head :title="$order->number" :back="route('logistics.orders.index', $project)" back-label="Angkutan">
        <x-slot:intro>{{ $order->type->name }}, {{ $order->origin }} ke {{ $order->destination }}</x-slot:intro>
        @if ($canPrint || $canEdit || $canSubmit || $canComplete)
            <x-slot:actions>
                @if ($canPrintRates)
                    <a href="{{ route('logistics.orders.pdf', [$project, $order]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak order</a>
                @endif
                @if ($canPrint)
                    <a href="{{ route('logistics.orders.pdf', [$project, $order, 'tanpa_tarif' => 1]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak untuk sopir</a>
                @endif
                @if ($canEdit)
                    <a href="{{ route('logistics.orders.edit', [$project, $order]) }}" @class(['btn', 'btn-main' => $canSeeRates && $status === TransportStatus::Requested])>{{ $canSeeRates && $status === TransportStatus::Requested ? 'Isi pelaksana dan tarif' : 'Ubah' }}</a>
                @endif
                @if ($canSubmit)
                    <button type="button" class="btn btn-main" wire:click="submitForApproval" wire:loading.attr="disabled" wire:target="submitForApproval">Ajukan persetujuan</button>
                @endif
                @if ($canComplete)
                    <button type="button" class="btn btn-main" wire:click="openCompletion" wire:loading.attr="disabled" wire:target="openCompletion"><x-icon name="truck" /> Catat volume aktual</button>
                @endif
            </x-slot:actions>
        @endif
    </x-page-head>

    @if ($isWithoutOfficer)
        <p class="mb-5 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">Belum ada yang bisa mengisi tarif di proyek ini. Minta administrator menambahkan Petugas Logistik sebagai anggota proyek.</p>
    @elseif ($status === TransportStatus::Requested && ! $canSeeRates)
        <p class="mb-5 rounded-panel bg-petrol-50 px-[18px] py-3">Permintaan ini sudah dikirim ke Petugas Logistik. Setelah pelaksana dan tarifnya diisi, order diajukan untuk disetujui.</p>
    @elseif ($order->isLate())
        <p class="mb-5 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">Tanggal angkutnya sudah lewat, tetapi volumenya belum dicatat. Biayanya belum masuk ke proyek.</p>
    @endif

    @if ($canPrint && $isCompanyUnnamed)
        <p class="mb-5 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">Nama dan alamat perusahaan belum diisi, jadi belum tampil di order yang dicetak. Administrator mengisinya di menu Pengaturan, bagian Perusahaan.</p>
    @endif

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach (array_filter([
            'Pelaksana' => $order->carrier(),
            $isCompleted ? 'Selesai diangkut' : 'Rencana diangkut' => ($order->completed_on ?? $order->transported_on)->translatedFormat('j M Y'),
            'Kendaraan' => $order->vehicle_number,
            'Penanggung jawab' => $order->responsible_name,
            'Nomor PO' => $order->purchase_order_reference,
            'Dibuat oleh' => $order->author->name,
        ]) as $label => $value)
            <div class="min-w-0 desk:max-w-[260px]">
                <dt class="text-sm text-muted">{{ $label }}</dt>
                <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
            </div>
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$status->tone()">{{ $status->label() }}</x-tag></dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid min-w-0 gap-5">
            <x-panel title="Muatan">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Yang diangkut</th>
                            <th class="text-right!">{{ $isCompleted ? 'Disetujui' : 'Volume' }}</th>
                            @if ($isCompleted)
                                <th class="text-right!">Aktual</th>
                            @endif
                            @if ($hasRates)
                                <th class="text-right!">Tarif</th>
                                <th class="text-right!">{{ $isCompleted ? 'Biaya' : 'Perkiraan' }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->lines as $line)
                            <tr wire:key="line-{{ $line->id }}">
                                <td><span class="break-words" style="font-weight: 600">{{ $line->description }}</span></td>
                                <td data-label="{{ $isCompleted ? 'Disetujui' : 'Volume' }}" class="desk:text-right">{{ IndonesianNumber::format($line->planned_quantity) }} {{ $line->unit->symbol }}</td>
                                @if ($isCompleted)
                                    <td data-label="Aktual" class="desk:text-right">{{ IndonesianNumber::format($line->actual_quantity ?? '0') }} {{ $line->unit->symbol }}</td>
                                @endif
                                @if ($hasRates)
                                    <td data-label="Tarif" class="desk:text-right">{{ $line->rate === null ? '' : IndonesianNumber::rupiah($line->rate)." per {$line->unit->symbol}" }}</td>
                                    <td data-label="{{ $isCompleted ? 'Biaya' : 'Perkiraan' }}" class="desk:text-right">{{ IndonesianNumber::rupiah($line->total ?? App\Modules\Logistics\Actions\SaveOrder::price($line->planned_quantity, $line->rate ?? '0')) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($hasRates)
                    <dl class="ml-auto grid gap-1.5 border-t border-line-soft px-[18px] py-3.5 desk:max-w-[380px] desk:border-t-0">
                        @if ($isCompleted)
                            <div class="flex justify-between gap-4"><dt class="text-muted">Yang disetujui</dt><dd>{{ IndonesianNumber::rupiah($order->estimated_total) }}</dd></div>
                        @endif
                        <div class="flex items-baseline justify-between gap-4 border-t border-line pt-2"><dt style="font-weight: 640">{{ $isCompleted ? 'Biaya proyek' : 'Perkiraan biaya' }}</dt><dd class="text-lg" style="font-weight: 680">{{ IndonesianNumber::rupiah($order->price()) }}</dd></div>
                    </dl>
                @endif
                @if ($isCompleted)
                    <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">Volumenya dicatat {{ $order->finisher?->name }}.@if ($order->completion_notes) {{ $order->completion_notes }}@endif</p>
                @endif
            </x-panel>

            @if ($canSeeRates && ($status->isIssued() || $payments->isNotEmpty()))
                <x-panel title="Pembayaran">
                    @if ($canPay || $canRefund)
                        <x-slot:aside>
                            <span class="flex flex-wrap gap-2">
                            @if ($canRefund)
                                <button type="button" class="btn btn-small" wire:click="openPayment(true)" wire:loading.attr="disabled" wire:target="openPayment">Catat uang kembali</button>
                            @endif
                            @if ($canPay)
                                <button type="button" class="btn btn-small" wire:click="openPayment(false)" wire:loading.attr="disabled" wire:target="openPayment">Catat pembayaran</button>
                            @endif
                            </span>
                        </x-slot:aside>
                    @endif
                    @if ($payments->isEmpty())
                        <p class="px-[18px] py-3.5 text-sm text-muted">{{ $isCompleted ? 'Belum ada pembayaran.' : 'Belum ada pembayaran. Uang muka bisa dicatat sebelum angkutannya selesai.' }}</p>
                    @else
                        <table class="data-table">
                            <thead><tr><th>Pembayaran</th><th>Tanggal</th><th class="text-right!">Jumlah</th>@if ($canCancelPayments)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
                            <tbody>
                                @foreach ($payments as $payment)
                                    <tr wire:key="payment-{{ $payment->id }}" @class(['text-muted' => $payment->cancelled_at])>
                                        <td>
                                            <span style="font-weight: 600">{{ $payment->isRefund() ? 'Uang kembali' : 'Dibayar' }}, {{ mb_strtolower($payment->method->label()) }}</span>
                                            @if ($payment->cancelled_at)
                                                <x-tag class="ml-1.5">Dibatalkan</x-tag>
                                            @endif
                                            @if ($payment->notes)
                                                <span class="block text-sm break-words text-muted">{{ $payment->notes }}</span>
                                            @endif
                                            @if ($payment->cancel_reason)
                                                <span class="block text-sm break-words">Alasan dibatalkan: {{ $payment->cancel_reason }}</span>
                                            @endif
                                        </td>
                                        <td data-label="Tanggal"><span>{{ $payment->paid_on->translatedFormat('j M Y') }}<span class="block text-sm text-muted">dicatat {{ $payment->author->name }}</span></span></td>
                                        <td data-label="Jumlah" @class(['whitespace-nowrap desk:text-right', 'line-through' => $payment->cancelled_at])>{{ IndonesianNumber::rupiah($payment->amount) }}</td>
                                        @if ($canCancelPayments)
                                            <td class="row-actions">
                                                @unless ($payment->cancelled_at)
                                                    <span class="flex justify-end max-desk:*:flex-1"><button type="button" class="btn btn-small" wire:click="openPaymentCancellation({{ $payment->id }})">Batalkan</button></span>
                                                @endunless
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @if ($status->isIssued())
                        <dl class="grid gap-1.5 border-t border-line-soft bg-[#f7f9f9] px-[18px] py-3">
                            <div class="flex justify-between gap-4"><dt class="text-muted">Sudah dibayar</dt><dd>{{ IndonesianNumber::rupiah($order->paid()) }}</dd></div>
                            <div class="flex justify-between gap-4" style="font-weight: 640">
                                <dt>{{ $order->unpaid()->isNegative() ? 'Lebih bayar' : ($isCompleted ? 'Sisa' : 'Sisa dari yang disetujui') }}@if ($paymentState && $isCompleted)<x-tag :tone="$paymentState->tone()" class="ml-2">{{ $paymentState->label() }}</x-tag>@endif</dt>
                                <dd>{{ IndonesianNumber::rupiah($order->unpaid()->abs()) }}</dd>
                            </div>
                        </dl>
                    @endif
                </x-panel>
            @endif

            @if ($order->notes)
                <x-panel title="Catatan untuk sopir"><p class="px-[18px] py-4 break-words whitespace-pre-line">{{ $order->notes }}</p></x-panel>
            @endif

            @if ($canCancel || $canReopen)
                <p class="flex flex-wrap gap-x-5 gap-y-2">
                    @if ($canReopen)
                        <button type="button" class="link" x-data x-on:click="$dispatch('open-dialog', { name: 'reopen' })">Batalkan catatan volume</button>
                    @endif
                    @if ($canCancel)
                        <button type="button" class="link" x-data x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan {{ $status === TransportStatus::Requested ? 'permintaan' : 'order' }} ini</button>
                    @endif
                </p>
            @endif
        </div>

        <div class="grid min-w-0 gap-5">
            <livewire:approvals::approval-panel :subject="$order" />
            <livewire:documents::attachment-panel :subject="$order" />
        </div>
    </div>

    @if ($canComplete)
        <x-dialog name="complete" title="Catat volume aktual">
            <form novalidate wire:submit="complete">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Hitung dari surat jalan atau catatan ritase. Biaya proyek mengikuti volume ini.</p>
                    @foreach ($order->lines as $line)
                        <x-input wire:key="actual-{{ $line->id }}" :label="$line->description.' ('.$line->unit->symbol.')'" name="actual.{{ $line->id }}" wire:model="actual.{{ $line->id }}" inputmode="decimal" autocomplete="off" :hint="'Disetujui '.IndonesianNumber::format($line->planned_quantity).' '.$line->unit->symbol.'. Tulis 0 bila tidak jadi diangkut.'" />
                    @endforeach
                    <div class="grid items-start gap-4 desk:grid-cols-2">
                        <x-date-input label="Tanggal selesai diangkut" name="completed_on" wire:model="completed_on" />
                        <x-input label="Nomor kendaraan" name="vehicle_number" wire:model="vehicle_number" maxlength="100" optional />
                    </div>
                    <x-input label="Keterangan" name="completion_notes" wire:model="completion_notes" maxlength="300" hint="Wajib bila volumenya melebihi yang disetujui." optional />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="complete">Simpan volume</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canPay || $canRefund)
        <x-dialog name="payment" :title="$isRefund ? 'Catat uang kembali' : 'Catat pembayaran'">
            <form novalidate wire:submit="recordPayment">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">
                        @if ($isRefund)
                            Uang yang dikembalikan {{ $order->carrier() }}, paling banyak {{ IndonesianNumber::rupiah($order->refundable()) }}.
                        @elseif ($isCompleted)
                            Yang belum dibayar {{ IndonesianNumber::rupiah($order->unpaid()) }}. Boleh dibayar sebagian.
                        @else
                            Uang muka, paling banyak {{ IndonesianNumber::rupiah($order->unpaid()) }}. Sisanya dibayar setelah volumenya dicatat.
                        @endif
                    </p>
                    <div class="grid items-start gap-4 desk:grid-cols-2">
                        <x-input label="Jumlah (Rp)" name="amount" wire:model="amount" inputmode="decimal" autocomplete="off" />
                        <x-date-input label="Tanggal" name="paid_on" wire:model="paid_on" />
                        <x-select label="Cara bayar" name="method" wire:model="method">
                            @foreach ($methods as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </x-select>
                        <x-input label="Keterangan" name="payment_notes" wire:model="payment_notes" maxlength="200" placeholder="Nomor referensi transfer" optional />
                    </div>
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="recordPayment">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canCancelPayments)
        <x-dialog name="cancel-payment" title="Batalkan catatan ini?">
            <form novalidate wire:submit="cancelPayment">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Hanya untuk yang salah catat. Catatannya tetap terlihat dengan tanda dibatalkan.</p>
                    <x-input label="Alasan" name="payment_reason" wire:model="payment_reason" maxlength="300" placeholder="Salah memilih order" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancelPayment">Batalkan catatan</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canReopen)
        <x-dialog name="reopen" title="Batalkan catatan volume?">
            <form novalidate wire:submit="reopen">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Biaya proyek dikurangi dengan catatan baru, dan volumenya bisa dicatat ulang. Pembayaran tidak berubah.</p>
                    <x-input label="Alasan" name="reopen_reason" wire:model="reopen_reason" maxlength="300" placeholder="Salah menghitung surat jalan" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="reopen">Batalkan volume</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan angkutan ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Catatannya tetap tersimpan dan bisa dibaca. Uang muka yang sudah dibayar harus dicatat kembali dulu.</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Tanahnya dipakai untuk urugan" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan angkutan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
