@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Procurement\Contracts\TaxMode;
@endphp

<div>
    <x-page-head :title="$rental->number" :back="route('equipment.rentals.index', $project)" back-label="Sewa alat">
        <x-slot:actions>
            @if ($canPrint)
                <a href="{{ route('equipment.rentals.pdf', [$project, $rental]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak pesanan</a>
            @endif
            @if ($canChange)
                <a href="{{ route('equipment.rentals.edit', [$project, $rental]) }}" class="btn">Ubah</a>
                <button type="button" class="btn btn-main" wire:click="submitForApproval" wire:loading.attr="disabled" wire:target="submitForApproval">Ajukan persetujuan</button>
            @endif
            @if ($canReturn)
                <a href="{{ $returnUrl }}" class="btn">Kembalikan ke vendor</a>
            @endif
            @if ($canReceive && $expected !== [])
                <a href="{{ route('equipment.rentals.receive', [$project, $rental]) }}" class="btn btn-main"><x-icon name="excavator" /> Catat kedatangan</a>
            @endif
            @if ($canClose)
                <button type="button" class="btn btn-main" x-data x-on:click="$dispatch('confirm', { title: 'Tutup sewa ini?', message: 'Semua alat sudah kembali ke vendor. Setelah ditutup, biayanya tidak bisa diubah lagi.', action: 'Tutup sewa', run: () => $wire.close() })">Tutup sewa</button>
            @endif
        </x-slot:actions>
    </x-page-head>

    @if ($canPrint && $isCompanyUnnamed)
        <p class="mb-5 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">Nama dan alamat perusahaan belum diisi, jadi belum tampil di surat pesanan. Administrator mengisinya di menu Pengaturan, bagian Perusahaan.</p>
    @endif

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        <div class="min-w-0 desk:max-w-[280px]">
            <dt class="text-sm text-muted">Vendor</dt>
            <dd class="break-words" style="font-weight: 640">{{ $rental->vendor->name }}</dd>
        </div>
        <div>
            <dt class="text-sm text-muted">Masa sewa</dt>
            <dd style="font-weight: 640">
                {{ $rental->starts_on->translatedFormat('j M') }} sampai {{ $rental->ends_on->translatedFormat('j M Y') }}
                @if ($rental->isOverdue())
                    <span class="flag block text-sm">Sudah lewat, alat masih di proyek</span>
                @endif
                @if ($canExtend)
                    <button type="button" class="link block text-sm" x-data x-on:click="$dispatch('open-dialog', { name: 'extend' })">Perpanjang</button>
                @endif
            </dd>
        </div>
        @if ($rental->delivery_address)
            <div class="min-w-0 desk:max-w-[280px]">
                <dt class="text-sm text-muted">Dikirim ke</dt>
                <dd class="break-words" style="font-weight: 640">{{ $rental->delivery_address }}</dd>
            </div>
        @endif
        <div>
            <dt class="text-sm text-muted">Dibuat oleh</dt>
            <dd style="font-weight: 640">{{ $rental->author->name }}</dd>
        </div>
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$rental->status->tone()">{{ $rental->status->label() }}</x-tag></dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid gap-5">
            <x-panel title="Alat yang disewa">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Alat</th>
                            <th class="text-right!">Jumlah</th>
                            @if ($rental->status->isIssued())
                                <th class="text-right!">Sudah datang</th>
                            @endif
                            @if ($canSeePrices)
                                <th class="text-right!">Tarif per unit</th>
                                <th class="text-right!">Perkiraan</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rental->items as $line)
                            <tr wire:key="line-{{ $line->id }}">
                                <td>
                                    <span style="font-weight: 600">{{ $line->item->name }}</span>
                                    <span class="block text-sm text-muted">{{ $line->item->code }}</span>
                                    @if ($line->notes)
                                        <span class="block text-sm break-words">{{ $line->notes }}</span>
                                    @endif
                                </td>
                                <td data-label="Jumlah" class="desk:text-right"><span>{{ $line->quantity }} unit<span class="block text-sm text-muted">{{ IndonesianNumber::format($line->duration) }} {{ $line->rate_basis->noun() }}</span></span></td>
                                @if ($rental->status->isIssued())
                                    <td data-label="Sudah datang" class="desk:text-right">{{ $line->units->count() }} unit</td>
                                @endif
                                @if ($canSeePrices)
                                    <td data-label="Tarif per unit" class="desk:text-right">{{ IndonesianNumber::rupiah($line->rate) }} per {{ $line->rate_basis->noun() }}</td>
                                    <td data-label="Perkiraan" class="desk:text-right">{{ IndonesianNumber::rupiah($line->line_total) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($canSeePrices)
                    <dl class="ml-auto grid gap-1.5 border-t border-line-soft px-[18px] py-3.5 desk:max-w-[380px] desk:border-t-0">
                        @if ((float) $rental->mobilization_cost > 0)
                            <div class="flex justify-between gap-4"><dt class="text-muted">Mobilisasi</dt><dd>{{ IndonesianNumber::rupiah($rental->mobilization_cost) }}</dd></div>
                        @endif
                        @if ($rental->tax_mode !== TaxMode::None)
                            <div class="flex justify-between gap-4"><dt class="text-muted">{{ $rental->tax_mode === TaxMode::Inclusive ? 'Sudah termasuk PPN' : 'PPN' }} {{ IndonesianNumber::format($rental->tax_rate) }}%{{ $rental->tax_portion === '1/1' ? '' : " x {$rental->tax_portion}" }}</dt><dd>{{ IndonesianNumber::rupiah($rental->tax_total) }}</dd></div>
                        @endif
                        <div class="flex items-baseline justify-between gap-4 border-t border-line pt-2"><dt style="font-weight: 640">Perkiraan nilai sewa</dt><dd class="text-lg" style="font-weight: 680">{{ IndonesianNumber::rupiah($rental->grand_total) }}</dd></div>
                    </dl>
                @endif
            </x-panel>

            @if ($canSeePrices && ($proposals !== [] || $charges->isNotEmpty()))
                <x-panel title="Biaya sewa">
                    @foreach ($proposals as $proposal)
                        <div wire:key="proposal-{{ $proposal->line->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line-soft bg-safety-wash px-[18px] py-3 text-safety-ink">
                            <p class="min-w-0">
                                <span class="flag break-words" style="font-weight: 600">{{ $proposal->line->item->name }}: {{ IndonesianNumber::format($proposal->quantity) }} {{ $proposal->line->rate_basis->noun() }} belum dicatat</span>
                                <span class="block text-sm">{{ $proposal->from->translatedFormat('j M Y') }} sampai {{ $proposal->until->translatedFormat('j M Y') }}</span>
                            </p>
                            @if ($canCharge)
                                <button type="button" class="btn btn-small" wire:click="openCharge({{ $proposal->line->id }})">Catat biaya</button>
                            @endif
                        </div>
                    @endforeach
                    @if ($charges->isEmpty())
                        <p class="px-[18px] py-3.5 text-sm text-muted">Belum ada biaya yang dicatat. Catat paling lambat setiap akhir bulan, supaya biaya proyek tetap mutakhir.</p>
                    @else
                        <table class="data-table">
                            <thead><tr><th>Biaya</th><th>Periode</th><th class="text-right!">Jumlah</th><th class="text-right!">Biaya proyek</th></tr></thead>
                            <tbody>
                                @foreach ($charges as $charge)
                                    <tr wire:key="charge-{{ $charge->id }}" @class(['text-muted' => $charge->isCancelled()])>
                                        <td>
                                            <span style="font-weight: 600">{{ $charge->item?->item->name ?? 'Mobilisasi' }}</span>
                                            @if ($charge->isCancelled())
                                                <x-tag class="ml-1.5">Dibatalkan</x-tag>
                                                <span class="block text-sm break-words">{{ $charge->cancel_reason }}</span>
                                            @elseif ($canVoid && $charge->item && $charges->whereNull('cancelled_at')->where('equipment_rental_item_id', $charge->equipment_rental_item_id)->last()?->id === $charge->id)
                                                <button type="button" class="link block text-sm" wire:click="openVoid({{ $charge->id }})">Batalkan</button>
                                            @endif
                                            @if ($charge->notes)
                                                <span class="block text-sm break-words">{{ $charge->notes }}</span>
                                            @endif
                                        </td>
                                        <td data-label="Periode"><span>{{ $charge->starts_on->translatedFormat('j M') }}@if ($charge->item) sampai {{ $charge->ends_on->translatedFormat('j M Y') }}@endif<span class="block text-sm text-muted">dicatat {{ $charge->author->name }}</span></span></td>
                                        <td data-label="Jumlah" class="desk:text-right">{{ $charge->item ? IndonesianNumber::format($charge->quantity)." {$charge->item->rate_basis->noun()}" : '1 kali' }}</td>
                                        <td data-label="Biaya proyek" @class(['desk:text-right', 'line-through' => $charge->isCancelled()])>{{ IndonesianNumber::rupiah($charge->cost) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-panel>
            @endif

            @if ($units->isNotEmpty())
                <x-panel title="Unit yang datang">
                    <table class="data-table">
                        <thead><tr><th>Unit</th><th>Datang</th><th>Status</th><th>Kondisi</th></tr></thead>
                        <tbody>
                            @foreach ($units as $unit)
                                <tr wire:key="unit-{{ $unit->id }}">
                                    <td>
                                        <a href="{{ route('equipment.units.show', $unit) }}" class="link">{{ $unit->item->name }}</a>
                                        <span class="block text-sm break-words text-muted">{{ collect([$unit->code, $unit->serial_number])->filter()->join(', ') }}</span>
                                    </td>
                                    <td data-label="Datang">{{ $unit->acquired_on?->translatedFormat('j M Y') }}</td>
                                    <td data-label="Status"><x-equipment::unit-status :$unit /></td>
                                    <td data-label="Kondisi">{{ $unit->condition->label() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-panel>
            @endif

            @if ($rental->terms)
                <x-panel title="Syarat untuk vendor"><p class="px-[18px] py-4 break-words whitespace-pre-line">{{ $rental->terms }}</p></x-panel>
            @endif

            @if ($canCancel)
                <p><button type="button" class="link" x-data x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan sewa ini</button></p>
            @endif
        </div>

        <div class="grid gap-5">
            <livewire:approvals::approval-panel :subject="$rental" />
            <livewire:documents::attachment-panel :subject="$rental" />
        </div>
    </div>

    @if ($canCharge && $proposals !== [])
        <x-dialog name="charge" title="Catat biaya sewa">
            <form novalidate wire:submit="charge">
                <div class="grid gap-4 p-[18px]">
                    @if ($chosen)
                        <p>{{ $chosen->line->item->name }}, mulai {{ $chosen->from->translatedFormat('j F Y') }}. Hari kedatangan dan hari pengembalian ikut dihitung.</p>
                    @endif
                    <div class="grid items-start gap-4 desk:grid-cols-2">
                        <x-date-input label="Dihitung sampai" name="charge_until" wire:model.live="charge_until" />
                        <x-input label="Jumlah {{ $chosen?->line->rate_basis->noun() }}" name="charge_quantity" inputmode="decimal" wire:model="charge_quantity" />
                    </div>
                    @if ($chosen)
                        <div class="rounded-lg bg-petrol-50 px-3.5 py-3 text-sm">
                            <p style="font-weight: 600">Hitungan aplikasi: {{ IndonesianNumber::format($chosen->quantity) }} {{ $chosen->line->rate_basis->noun() }} x {{ IndonesianNumber::rupiah($chosen->line->rate) }}</p>
                            <ul class="mt-1 text-muted">
                                @foreach ($chosen->units as $row)
                                    <li>{{ $row['code'] }}: {{ $row['days'] }} hari di proyek{{ $chosen->line->rate_basis->days() === null ? ', '.IndonesianNumber::format($row['hours']).' jam pakai' : '' }}</li>
                                @endforeach
                            </ul>
                            @if (($chosen->line->rate_basis->days() ?? 1) > 1)
                                <p class="mt-1 text-muted">Satu {{ $chosen->line->rate_basis->noun() }} dihitung {{ $chosen->line->rate_basis->days() }} hari.</p>
                            @endif
                        </div>
                    @endif
                    <x-input label="Keterangan" name="charge_notes" wire:model="charge_notes" maxlength="300" hint="Wajib bila jumlahnya berbeda dari hitungan aplikasi, misalnya karena ada batas jam minimum." optional />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled">Catat biaya</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canVoid)
        <x-dialog name="void" title="Batalkan biaya ini?">
            <form novalidate wire:submit="voidCharge">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Biaya proyek dikurangi dengan catatan baru, dan periodenya bisa dicatat ulang.</p>
                    <x-input label="Alasan" name="void_reason" wire:model="void_reason" maxlength="300" placeholder="Salah menghitung hari" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="voidCharge">Batalkan biaya</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canExtend)
        <x-dialog name="extend" title="Perpanjang masa sewa">
            <form novalidate wire:submit="extend">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Sekarang sampai {{ $rental->ends_on->translatedFormat('j F Y') }}. Biaya setelah tanggal itu baru bisa dicatat bila masa sewanya diperpanjang.</p>
                    <x-date-input label="Diperpanjang sampai" name="extended_until" wire:model="extended_until" />
                    <x-input label="Alasan" name="extension_reason" wire:model="extension_reason" maxlength="300" placeholder="Galian belum selesai karena hujan" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="extend">Perpanjang</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan sewa ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Sewa tetap tersimpan dan bisa dibaca. Alatnya bisa dipesan lagi lewat sewa atau pembelian lain.</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Pindah ke vendor lain" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan sewa</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
