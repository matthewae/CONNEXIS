@php
    use App\Core\Support\IndonesianNumber;
@endphp

<div>
    <x-page-head :title="$advance ? 'Ubah kasbon' : 'Ajukan kasbon'" :back="$advance ? route('workforce.cash-advances.show', [$project, $advance]) : route('workforce.cash-advances.index', $project)" :back-label="$advance ? $advance->number : 'Kasbon'">
        <x-slot:intro>Setelah dikirim, kasbon menunggu persetujuan. Uangnya baru dicatat keluar saat dibayar.</x-slot:intro>
    </x-page-head>

    <form novalidate wire:submit="save" class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <x-panel>
            <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                <x-select label="Pekerja" name="worker_id" wire:model.live="worker_id" field-class="desk:col-span-2">
                    <option value="">Pilih pekerja</option>
                    @foreach ($crew as $member)
                        <option value="{{ $member->worker_id }}">{{ $member->worker->name }}, {{ $member->worker->position->name }}</option>
                    @endforeach
                </x-select>
                <x-input label="Jumlah kasbon" name="amount" wire:model.live.blur="amount" inputmode="numeric" maxlength="16" placeholder="500.000" />
                <x-date-input label="Tanggal pengajuan" name="requested_on" wire:model.live="requested_on" :hint="$payday ? 'Dibayar '.$payday->translatedFormat('l, j F Y').'.' : null" />
                <x-input label="Keperluan" name="purpose" wire:model="purpose" maxlength="200" placeholder="Biaya sekolah anak" field-class="desk:col-span-2" />
            </div>
            <x-form-actions label="Kirim untuk disetujui" :cancel="$advance ? route('workforce.cash-advances.show', [$project, $advance]) : route('workforce.cash-advances.index', $project)" />
        </x-panel>

        <x-panel title="Kemampuan membayar kembali">
            @if ($worker === null)
                <p class="px-[18px] py-4 text-muted">Pilih pekerjanya untuk melihat sisa kasbon dan perkiraan potongannya.</p>
            @else
                <dl class="grid gap-3 px-[18px] py-4">
                    <div class="flex items-baseline justify-between gap-4"><dt class="text-muted">Sisa kasbon sekarang</dt><dd style="font-weight: 640">{{ IndonesianNumber::rupiah($outstanding) }}</dd></div>
                    <div class="flex items-baseline justify-between gap-4"><dt class="text-muted">Potongan paling banyak seminggu</dt><dd style="font-weight: 640">{{ $perWeek ? IndonesianNumber::rupiah($perWeek) : 'Belum diketahui' }}</dd></div>
                    @if ($weeks)
                        <div class="flex items-baseline justify-between gap-4 border-t border-line-soft pt-3"><dt>Lunas setelah kira-kira</dt><dd style="font-weight: 680">{{ $weeks }} minggu</dd></div>
                    @endif
                </dl>
                <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">
                    @if ($perWeek)
                        Dihitung dari {{ $workDays }} hari kerja penuh dengan batas potongan {{ IndonesianNumber::format($cap) }}%. Sisa kasbon mencakup semua proyek.
                    @else
                        Tarif harian {{ $worker->name }} belum diisi, jadi potongannya belum bisa diperkirakan.
                    @endif
                </p>
            @endif
        </x-panel>
    </form>
</div>
