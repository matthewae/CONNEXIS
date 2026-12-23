<div class="max-w-[960px]">
    <x-page-head
        :title="$project ? 'Pengaturan proyek' : 'Pengaturan'"
        :back="$project ? route('projects.show', $project) : null"
        :back-label="$project?->name"
    >
        <x-slot:intro>Margin mengubah biaya internal menjadi harga klien. Aturan yang paling khusus dipakai lebih dulu: barang, lalu kategori, lalu modul.</x-slot:intro>
    </x-page-head>

    <x-nav.tabs :$project />

    @if ($needsContractCheck)
        <p class="mb-5 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">Proyek ini swakelola pemerintah, jadi margin perusahaan tidak dipakai. Atur margin di sini hanya bila kontraknya membolehkan.</p>
    @endif

    <x-panel title="Margin per modul" class="mb-5">
        <ul class="rows">
            @foreach ($modules as $key => $module)
                @php
                    $target = "module:{$key}";
                    $rule = $current[$target] ?? null;
                    $company = $inherited[$target] ?? null;
                    $hasOwn = $rule?->method !== null;
                    $shown = $hasOwn ? $rule : ($company?->method !== null ? $company : null);
                @endphp
                <li wire:key="margin-{{ $key }}" class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                    <div class="flex min-w-0 flex-[1_1_260px] items-start gap-3.5">
                        <x-icon :name="$module->icon()" class="mt-0.5 text-petrol-600" />
                        <div>
                            <p style="font-weight: 600">{{ $module->name() }}</p>
                            <x-margin-schedule :entries="$scheduled[$target] ?? []" :$canManage />
                        </div>
                    </div>
                    <div class="flex items-start gap-4 max-desk:w-full max-desk:justify-between">
                        <div class="desk:text-right">
                            <p style="font-weight: 640">{{ $shown?->describe() ?? 'Belum diatur' }}</p>
                            <p class="text-sm text-muted">
                                @if ($hasOwn)
                                    Sejak {{ $rule->effective_from->translatedFormat('j M Y') }}
                                @elseif ($shown)
                                    Mengikuti perusahaan
                                @else
                                    Harga klien belum bisa dihitung
                                @endif
                            </p>
                        </div>
                        @if ($canManage)
                            <button type="button" class="btn btn-small" wire:click="edit('{{ $target }}')" aria-label="Ubah margin {{ $module->name() }}">Ubah</button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </x-panel>

    <x-panel title="Margin khusus kategori dan barang">
        @if ($canManage)
            <x-slot:aside><button type="button" class="btn btn-small" wire:click="edit"><x-icon name="plus" /> Tambah margin khusus</button></x-slot:aside>
        @endif

        @if ($special->isEmpty())
            <x-empty title="Belum ada margin khusus">Semua barang memakai margin modulnya{{ $project && ! $needsContractCheck ? ' atau margin khusus perusahaan' : '' }}.</x-empty>
        @else
            <ul class="rows">
                @foreach ($special as $target => $latest)
                    @php($rule = $current[$target] ?? null)
                    <li wire:key="special-{{ $target }}" class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                        <div class="min-w-0 flex-[1_1_260px]">
                            <p style="font-weight: 600">{{ $latest->item?->name ?? $latest->category->name }}</p>
                            <p class="text-sm text-muted">{{ $latest->item ? "Barang {$latest->item->code}" : 'Kategori' }}</p>
                            <x-margin-schedule :entries="$scheduled[$target] ?? []" :$canManage />
                        </div>
                        <div class="flex items-start gap-4 max-desk:w-full max-desk:justify-between">
                            <div class="desk:text-right">
                                <p style="font-weight: 640">{{ $rule?->describe() ?? 'Belum berlaku' }}</p>
                                @if ($rule)
                                    <p class="text-sm text-muted">Sejak {{ $rule->effective_from->translatedFormat('j M Y') }}</p>
                                @endif
                            </div>
                            @if ($canManage)
                                <button type="button" class="btn btn-small" wire:click="edit('{{ $target }}')" aria-label="Ubah margin {{ $latest->item?->name ?? $latest->category->name }}">Ubah</button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-panel>

    @if ($canManage)
        <x-dialog name="margin" :title="$targetName === '' ? 'Tambah margin khusus' : 'Margin '.$targetName">
            <form novalidate wire:submit="save">
                <div class="grid gap-4 p-[18px]">
                    @if ($targetName === '')
                        <x-select label="Berlaku untuk" name="target" wire:model="target">
                            <option value="">Pilih kategori atau barang</option>
                            <optgroup label="Kategori">
                                @foreach ($categories as $category)
                                    <option value="category:{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </optgroup>
                            <optgroup label="Barang">
                                @foreach ($items as $item)
                                    <option value="item:{{ $item->id }}">{{ $item->name }} ({{ $item->code }})</option>
                                @endforeach
                            </optgroup>
                        </x-select>
                    @endif

                    <x-select label="Cara hitung" name="method" wire:model.live="method">
                        @foreach ($methods as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                        @if ($targetName !== '')
                            <option value="none">{{ $project && ! $needsContractCheck ? 'Ikuti aturan yang lebih umum' : 'Tanpa margin khusus' }}</option>
                        @endif
                    </x-select>

                    @if ($method !== 'none')
                        <x-input
                            :label="$method === 'percentage' ? 'Persen' : 'Rupiah per satuan'"
                            name="value"
                            wire:model.live.blur="value"
                            inputmode="decimal"
                            maxlength="22"
                            :placeholder="$method === 'percentage' ? '15' : '5.000'"
                            :hint="$example ? 'Contoh: biaya Rp100.000 menjadi '.$example.' di harga klien.' : 'Dihitung dari biaya internal, belum termasuk pajak.'"
                        />
                    @endif

                    <x-date-input label="Mulai berlaku" name="effective_from" wire:model="effective_from" hint="Laporan yang sudah final tidak ikut berubah." />

                    @if ($needsContractCheck && $method !== 'none')
                        <div class="rounded-control bg-safety-wash px-3.5 py-3 text-safety-ink">
                            <label class="flex items-start gap-2.5" style="font-weight: 600"><input type="checkbox" class="check mt-0.5" wire:model="confirmed"> Saya sudah memeriksa kontrak dan margin dibolehkan untuk proyek ini.</label>
                            @error('confirmed') <p class="mt-1 text-sm text-bad" style="font-weight: 560">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
