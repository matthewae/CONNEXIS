<div class="max-w-[960px]">
    <x-page-head title="Pengaturan">
        <x-slot:intro>Modul yang dimatikan di sini hilang dari semua proyek. Datanya tetap tersimpan dan kembali tampil saat diaktifkan lagi.</x-slot:intro>
    </x-page-head>

    <x-nav.tabs />

    <x-panel>
        <ul class="rows">
            @foreach ($registry->business() as $key => $module)
                <li wire:key="module-{{ $key }}">
                    <label class="flex items-start gap-3.5">
                        <x-icon :name="$module->icon()" class="mt-0.5 text-petrol-600" />
                        <span class="min-w-0 flex-1">
                            <span class="block" style="font-weight: 600">{{ $module->name() }}</span>
                            <span class="block text-sm text-muted">{{ $module->description() }} Dipakai {{ $projectCounts[$key] ?? 0 }} proyek.</span>
                        </span>
                        <x-switch toggle="toggle('{{ $key }}', $el.checked)" :checked="$modules->isEnabledForCompany($key)" />
                    </label>
                </li>
            @endforeach
        </ul>
        <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">
            Halaman setiap modul muncul di menu setelah modulnya selesai dibangun. Modul untuk satu proyek diatur dari halaman proyek itu.
        </p>
    </x-panel>
</div>
