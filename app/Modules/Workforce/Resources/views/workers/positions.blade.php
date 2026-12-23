<div class="max-w-[760px]">
    <x-page-head title="Jabatan" :back="route('workforce.workers.index')" back-label="Pekerja">
        <x-slot:intro>Dipakai bersama oleh semua proyek. Jabatan tampil di rekap kehadiran untuk klien.</x-slot:intro>
        @if ($canManage)
            <x-slot:actions><button type="button" class="btn btn-main" wire:click="create"><x-icon name="plus" /> Tambah jabatan</button></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <table class="data-table">
            <thead><tr><th>Nama</th><th>Pekerja</th>@if ($canManage)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
            <tbody>
                @foreach ($positions as $position)
                    <tr wire:key="position-{{ $position->id }}">
                        <td>
                            <span style="font-weight: 600">{{ $position->name }}</span>
                            @unless ($position->is_active)
                                <x-tag class="ml-1.5">Nonaktif</x-tag>
                            @endunless
                        </td>
                        <td data-label="Pekerja">{{ $position->workers_count }}</td>
                        @if ($canManage)
                            <td class="row-actions">
                                <span class="flex justify-end gap-2 max-desk:*:flex-1">
                                    <button type="button" class="btn btn-small" wire:click="edit({{ $position->id }})">Ubah</button>
                                    @if ($position->workers_count === 0)
                                        <button type="button" class="btn btn-small" x-on:click="$dispatch('confirm', {
                                            title: @js("Hapus jabatan {$position->name}?"),
                                            message: 'Jabatan ini belum dipakai pekerja mana pun.',
                                            action: 'Hapus',
                                            run: () => $wire.delete({{ $position->id }}),
                                        })">Hapus</button>
                                    @endif
                                </span>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-panel>

    @if ($canManage)
        <x-dialog name="position" :title="$editingId ? 'Ubah jabatan' : 'Tambah jabatan'">
            <form novalidate wire:submit="save">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Nama jabatan" name="name" wire:model="name" maxlength="80" placeholder="Tukang keramik" />
                    @if ($editingId)
                        <label class="flex items-start gap-3">
                            <input type="checkbox" role="switch" class="switch" wire:model="is_active">
                            <span>Bisa dipilih untuk pekerja baru<span class="block text-sm text-muted">Pekerja yang sudah memakainya tidak berubah.</span></span>
                        </label>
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
