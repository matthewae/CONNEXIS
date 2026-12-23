<div class="max-w-[960px]">
    <x-page-head title="Server">
        <x-slot:intro>Memeriksa apakah hosting memenuhi kebutuhan aplikasi, dan menyimpan cadangan data. Versi aplikasi: {{ $version }}.</x-slot:intro>
        <x-slot:actions>
            <a href="{{ route('system.report') }}" target="_blank" rel="noopener" class="btn"><x-icon name="file" /> Laporan PDF</a>
        </x-slot:actions>
    </x-page-head>

    <x-nav.tabs />

    <div class="grid gap-5">
        <x-panel title="Pemeriksaan">
            <x-slot:aside>
                @if ($problems === 0)
                    <x-tag tone="good">Semua baik</x-tag>
                @else
                    <x-tag tone="wait">{{ $problems }} hal perlu diperiksa</x-tag>
                @endif
            </x-slot:aside>
            <ul class="rows">
                @foreach ($checks as $check)
                    <li wire:key="check-{{ Str::slug($check->label) }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-6 gap-y-1 desk:grid-cols-[190px_minmax(0,1fr)_auto]">
                        <p style="font-weight: 600">{{ $check->label }}</p>
                        <div class="min-w-0 max-desk:order-last max-desk:col-span-2">
                            <p class="break-words">{{ $check->value }}</p>
                            @if ($check->advice)
                                <p class="max-w-[62ch] text-sm break-words text-muted">{{ $check->advice }}</p>
                            @endif
                        </div>
                        <p><x-tag :tone="$check->state->tone()">{{ $check->state->label() }}</x-tag></p>
                    </li>
                @endforeach
            </ul>
            <footer class="flex flex-wrap gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:w-full">
                <button type="button" class="btn" wire:click="sendTestMail" wire:loading.attr="disabled" wire:target="sendTestMail">
                    <span wire:loading.remove wire:target="sendTestMail">Kirim email uji</span>
                    <span wire:loading wire:target="sendTestMail">Mengirim...</span>
                </button>
                @if ($environmentIsStale)
                    <button type="button" class="btn btn-main" wire:click="applyEnvironment" wire:loading.attr="disabled" wire:target="applyEnvironment">Terapkan .env</button>
                @endif
            </footer>
        </x-panel>

        <x-panel title="Cadangan di server ini">
            <x-slot:aside>
                <button type="button" class="btn btn-small" wire:click="backup" wire:loading.attr="disabled" wire:target="backup">
                    <span wire:loading.remove wire:target="backup">Cadangkan sekarang</span>
                    <span wire:loading wire:target="backup">Mencadangkan...</span>
                </button>
            </x-slot:aside>
            @if ($backups === [])
                <x-empty title="Belum ada cadangan">Setelah cron terpasang, database dicadangkan setiap malam.</x-empty>
            @else
                <ul class="rows">
                    @foreach ($backups as $file)
                        <li wire:key="{{ $file->name }}" class="flex flex-wrap items-center justify-between gap-x-5 gap-y-2.5">
                            <div class="min-w-0 flex-[1_1_260px]">
                                <p style="font-weight: 600">{{ $file->createdAt->translatedFormat('j M Y, H.i') }}</p>
                                <p class="text-sm break-words text-muted">{{ $file->hasDatabase() ? 'Database' : 'Berkas dokumen' }}, {{ App\Core\Support\IndonesianNumber::fileSize($file->size) }}</p>
                            </div>
                            @if (in_array($file->name, $downloadable, true))
                                <a href="{{ route('system.backup', $file->name) }}" class="btn btn-small max-desk:w-full">Unduh</a>
                            @else
                                <span class="text-sm text-muted">Tanpa kata sandi, tidak bisa diunduh</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">Cadangan memuat seluruh data perusahaan dan dibuka dengan BACKUP_PASSWORD memakai 7-Zip. Cara mengembalikan data ada di panduan pemasangan.</p>
        </x-panel>
    </div>
</div>
