<div class="max-w-[760px]">
    <x-page-head title="Hari libur" :back="route('workforce.workers.index')" back-label="Pekerja">
        <x-slot:intro>Isi setiap tahun dari Surat Keputusan Bersama tentang hari libur nasional. Orang yang bekerja pada tanggal ini dibayar menurut aturan hari libur di Pengaturan. Hari Minggu tidak perlu diisi.</x-slot:intro>
    </x-page-head>

    <x-panel>
        @if ($canManage)
            <form novalidate wire:submit="save" class="grid items-start gap-3 border-b border-line-soft bg-petrol-50 px-[18px] py-3.5 desk:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)_auto]">
                <x-date-input label="Tanggal" name="holiday_on" wire:model="holiday_on" />
                <x-input label="Nama hari libur" name="name" wire:model="name" maxlength="80" placeholder="Hari Kemerdekaan" />
                <button type="submit" class="btn btn-main desk:mt-[23px]" wire:loading.attr="disabled" wire:target="save">Tambah</button>
            </form>
        @endif

        @if ($holidays->isEmpty())
            <x-empty title="Belum ada hari libur">Selama kosong, hanya hari istirahat mingguan yang dihitung sebagai hari libur.</x-empty>
        @else
            <ul class="rows">
                @foreach ($holidays as $holiday)
                    <li wire:key="holiday-{{ $holiday->id }}" class="flex items-center justify-between gap-4">
                        <span class="min-w-0"><span class="block break-words" style="font-weight: 600">{{ $holiday->name }}</span><span class="block text-sm text-muted">{{ $holiday->holiday_on->translatedFormat('l, j F Y') }}</span></span>
                        @if ($canManage)
                            <button type="button" class="btn btn-small" x-on:click="$dispatch('confirm', {
                                title: @js("Hapus {$holiday->name}?"),
                                message: 'Upah yang belum diajukan dihitung ulang tanpa hari libur ini.',
                                action: 'Hapus',
                                run: () => $wire.delete({{ $holiday->id }}),
                            })">Hapus</button>
                        @endif
                    </li>
                @endforeach
            </ul>
            {{ $holidays->links() }}
        @endif
    </x-panel>
</div>
