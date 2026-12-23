<div class="max-w-[960px]">
    <x-page-head title="Pengaturan">
        <x-slot:intro>Peran yang menyetujui setiap jenis dokumen, dari atas ke bawah. Pengajuan yang sedang berjalan tetap memakai urutan lama.</x-slot:intro>
    </x-page-head>

    <x-nav.tabs />

    <div class="grid gap-5">
        @foreach ($types as $key => $type)
            <x-panel :title="$type->label" wire:key="type-{{ $key }}">
                <form novalidate wire:submit="save('{{ $key }}')">
                    <ol class="grid gap-3 p-[18px]">
                        @foreach ($steps[$key] as $index => $roleId)
                            <li wire:key="{{ $key }}-{{ $index }}" class="flex items-start gap-3">
                                <span class="mt-[25px] grid size-10 shrink-0 place-items-center rounded-full bg-petrol-100 text-petrol-900" style="font-weight: 700" aria-hidden="true">{{ $index + 1 }}</span>
                                <x-select label="Tahap {{ $index + 1 }}" name="steps.{{ $key }}.{{ $index }}" wire:model="steps.{{ $key }}.{{ $index }}" field-class="min-w-0 flex-1 desk:max-w-[380px]">
                                    <option value="">Pilih peran</option>
                                    @foreach ($roles[$key] as $role)
                                        <option value="{{ $role->id }}">{{ $role->label }}</option>
                                    @endforeach
                                </x-select>
                                @if (count($steps[$key]) > 1)
                                    <button type="button" class="btn btn-plain mt-[25px] px-2" wire:click="removeStep('{{ $key }}', {{ $index }})" aria-label="Hapus tahap {{ $index + 1 }}"><x-icon name="close" /></button>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                    <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-line-soft px-[18px] py-3.5">
                        @if (count($steps[$key]) < $maxSteps)
                            <button type="button" class="btn" wire:click="addStep('{{ $key }}')"><x-icon name="plus" /> Tambah tahap</button>
                        @else
                            <span></span>
                        @endif
                        <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
                    </footer>
                </form>
            </x-panel>
        @endforeach
    </div>
    <p class="mt-4 max-w-[70ch] text-sm text-muted">Hanya peran yang memiliki izin menyetujui yang tampil di daftar. Pengaju tidak pernah bisa menyetujui dokumennya sendiri.</p>
</div>
