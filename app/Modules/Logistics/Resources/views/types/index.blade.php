<div class="max-w-[760px]">
    <x-page-head title="Jenis angkutan" :back="route('projects.index')" back-label="Proyek">
        <x-slot:intro>Dipakai bersama oleh semua proyek. Jenisnya tampil di rekap angkutan untuk klien.</x-slot:intro>
        @if ($canManage)
            <x-slot:actions><button type="button" class="btn btn-main" wire:click="create"><x-icon name="plus" /> Tambah jenis</button></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <table class="data-table">
            <thead><tr><th>Nama</th><th>Dipakai</th>@if ($canManage)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
            <tbody>
                @foreach ($types as $type)
                    <tr wire:key="type-{{ $type->id }}">
                        <td>
                            <span style="font-weight: 600">{{ $type->name }}</span>
                            @unless ($type->is_active)
                                <x-tag class="ml-1.5">Nonaktif</x-tag>
                            @endunless
                        </td>
                        <td data-label="Dipakai">{{ $type->orders_count }} order</td>
                        @if ($canManage)
                            <td class="row-actions">
                                <span class="flex justify-end gap-2 max-desk:*:flex-1">
                                    <button type="button" class="btn btn-small" wire:click="edit({{ $type->id }})">Ubah</button>
                                    @if ($type->orders_count === 0)
                                        <button type="button" class="btn btn-small" x-on:click="$dispatch('confirm', {
                                            title: @js("Hapus jenis {$type->name}?"),
                                            message: 'Jenis ini belum dipakai order mana pun.',
                                            action: 'Hapus',
                                            run: () => $wire.delete({{ $type->id }}),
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
        <x-dialog name="type" :title="$editingId ? 'Ubah jenis angkutan' : 'Tambah jenis angkutan'">
            <form novalidate wire:submit="save">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Nama jenis" name="name" wire:model="name" maxlength="80" placeholder="Buang puing" />
                    @if ($editingId)
                        <label class="flex items-start gap-3">
                            <input type="checkbox" role="switch" class="switch" wire:model="is_active">
                            <span>Bisa dipilih untuk order baru<span class="block text-sm text-muted">Order yang sudah memakainya tidak berubah.</span></span>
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
