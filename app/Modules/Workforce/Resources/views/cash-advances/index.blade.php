@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\CashAdvanceStatus;
    use App\Modules\Workforce\Reports\CashAdvanceReport;
@endphp

<div>
    <x-page-head title="Kasbon">
        <x-slot:intro>Dibayar setiap {{ $payday->translatedFormat('l') }}, berikutnya {{ $payday->translatedFormat('j F Y') }}. Potongannya paling banyak {{ IndonesianNumber::format($cap) }}% dari pendapatan seminggu, sisanya dibawa ke minggu berikutnya.</x-slot:intro>
        @if ($canPrint || $canRequest)
            <x-slot:actions>
                @if ($canPrint)
                    <a href="{{ route('projects.reports.index', [$project, 'laporan' => CashAdvanceReport::KEY]) }}" class="btn"><x-icon name="print" /> Cetak atau Excel</a>
                @endif
                @if ($canRequest)
                    <a href="{{ route('workforce.cash-advances.create', $project) }}" class="btn btn-main"><x-icon name="plus" /> Ajukan kasbon</a>
                @endif
            </x-slot:actions>
        @endif
    </x-page-head>

    <div @class(['grid items-start gap-5', 'wide:grid-cols-[minmax(0,1fr)_330px]' => $owing->isNotEmpty()])>
        <div class="grid min-w-0 gap-5">
            @if ($payable->isNotEmpty())
                <x-panel title="Siap dibayar">
                    <x-slot:aside><x-tag tone="wait">{{ $payable->count() }} kasbon</x-tag></x-slot:aside>
                    <form novalidate wire:submit="pay" x-data="{
                        amounts: @js($payable->mapWithKeys(fn ($advance) => [$advance->id => (int) $advance->amount])),
                        total() { return $wire.selected.reduce((sum, id) => sum + (this.amounts[id] ?? 0), 0) },
                    }">
                        <ul class="rows">
                            @foreach ($payable as $advance)
                                <li wire:key="payable-{{ $advance->id }}" class="flex items-start gap-3">
                                    <input type="checkbox" class="check mt-0.5" value="{{ $advance->id }}" wire:model="selected" aria-label="Bayar kasbon {{ $advance->worker->name }}">
                                    <div class="min-w-0 flex-1">
                                        <a href="{{ route('workforce.cash-advances.show', [$project, $advance]) }}" class="link break-words">{{ $advance->worker->name }}</a>
                                        <p class="text-sm break-words text-muted">{{ $advance->purpose }}</p>
                                    </div>
                                    <p class="shrink-0 text-right"><span style="font-weight: 640">{{ IndonesianNumber::rupiah($advance->amount) }}</span><span class="block text-sm text-muted">{{ $advance->pay_on->translatedFormat('l, j M') }}</span></p>
                                </li>
                            @endforeach
                        </ul>
                        <div class="grid items-end gap-3 border-t border-line-soft bg-[#f7f9f9] px-[18px] py-3.5 desk:grid-cols-[1fr_180px_auto]">
                            <p class="flex items-baseline justify-between gap-3 desk:block">
                                <span class="text-sm text-muted">Uang yang disiapkan</span>
                                <span class="block text-lg" style="font-weight: 680" x-text="'Rp' + total().toLocaleString('id-ID')">{{ IndonesianNumber::rupiah($payable->sum('amount')) }}</span>
                            </p>
                            <x-date-input label="Tanggal pembayaran" name="paid_on" wire:model="paid_on" bare />
                            <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="pay" x-bind:disabled="$wire.selected.length === 0">Catat sudah dibayar</button>
                            @foreach (['selected', 'paid_on'] as $field)
                                @error($field)
                                    <p class="text-sm text-bad desk:col-span-3" style="font-weight: 560" @if ($field === 'paid_on') id="paid_on-note" @endif>{{ $message }}</p>
                                @enderror
                            @endforeach
                        </div>
                    </form>
                </x-panel>
            @endif

            <x-panel title="Daftar kasbon">
                <x-slot:aside>
                    <label for="status" class="sr-only">Tampilkan kasbon</label>
                    <select id="status" wire:model.live="status" class="control w-auto!">
                        <option value="">Semua kasbon</option>
                        @foreach ($statuses as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </x-slot:aside>
                @if ($advances->isEmpty())
                    <x-empty title="{{ $status === '' ? 'Belum ada kasbon' : 'Tidak ada kasbon dengan status ini' }}">
                        {{ $status === '' ? 'Pengajuan kasbon dan sisanya akan tampil di sini.' : 'Pilih status lain untuk melihat kasbon lainnya.' }}
                    </x-empty>
                @else
                    <table class="data-table">
                        <thead><tr><th>Pekerja</th><th>Diajukan</th><th class="text-right!">Jumlah</th><th class="text-right!">Sisa</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($advances as $advance)
                                <tr wire:key="advance-{{ $advance->id }}">
                                    <td>
                                        <a href="{{ route('workforce.cash-advances.show', [$project, $advance]) }}" class="link">{{ $advance->worker->name }}</a>
                                        <span class="block text-sm break-words text-muted">{{ $advance->purpose }}</span>
                                    </td>
                                    <td data-label="Diajukan" class="whitespace-nowrap">{{ $advance->requested_on->translatedFormat('j M Y') }}</td>
                                    <td data-label="Jumlah" class="whitespace-nowrap desk:text-right">{{ IndonesianNumber::rupiah($advance->amount) }}</td>
                                    <td data-label="Sisa" class="whitespace-nowrap desk:text-right">
                                        @if ($advance->status === CashAdvanceStatus::Paid)
                                            {{ IndonesianNumber::rupiah($advance->outstanding()) }}
                                        @else
                                            <span class="text-muted">Belum dibayar</span>
                                        @endif
                                    </td>
                                    <td data-label="Status"><x-tag :tone="$advance->statusTone()">{{ $advance->statusLabel() }}</x-tag></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    {{ $advances->links() }}
                @endif
            </x-panel>
        </div>

        @if ($owing->isNotEmpty())
            <x-panel title="Sisa per pekerja">
                <ul class="rows">
                    @foreach ($owing as $row)
                        <li class="flex items-baseline justify-between gap-3 py-2!">
                            <span class="min-w-0"><span class="block break-words" style="font-weight: 600">{{ $row['name'] }}</span>
                                @if ($row['project']->isLessThan($row['amount']))
                                    <span class="block text-sm text-muted">{{ $row['project']->isZero() ? 'Dari proyek lain' : 'Termasuk dari proyek lain' }}</span>
                                @endif
                            </span>
                            <span class="shrink-0">{{ IndonesianNumber::rupiah($row['amount']) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="flex justify-between gap-4 border-t border-line-soft bg-[#f7f9f9] px-[18px] py-3" style="font-weight: 640"><span>Jumlah</span><span>{{ IndonesianNumber::rupiah($owed) }}</span></p>
            </x-panel>
        @endif
    </div>
</div>
