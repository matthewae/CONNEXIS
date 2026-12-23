<div>
    <x-page-head title="Vendor">
        <x-slot:intro>Toko, penyewaan alat, dan jasa angkutan. Mereka tidak mendapat akun dan tidak tampil di laporan eksternal.</x-slot:intro>
        @if ($canManage)
            <x-slot:actions><button type="button" class="btn btn-main" wire:click="create"><x-icon name="plus" /> Tambah vendor</button></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_180px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nama vendor</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_180px]">
                <label for="filter_type" class="mb-1 block text-sm text-muted" style="font-weight: 560">Jenis</label>
                <select id="filter_type" wire:model="filter_type" class="control">
                    <option value="">Semua jenis</option>
                    @foreach ($types as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:w-full"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($vendors->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada vendor yang cocok' : 'Belum ada vendor'">
                {{ $isFiltered ? 'Periksa ejaannya atau kosongkan pencarian.' : 'Tambahkan toko atau penyedia yang biasa melayani proyek.' }}
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Nama</th><th>Jenis</th><th>Kontak</th>@if ($canManage)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
                <tbody>
                    @foreach ($vendors as $vendor)
                        <tr wire:key="vendor-{{ $vendor->id }}">
                            <td>
                                <span style="font-weight: 600">{{ $vendor->name }}</span>
                                @unless ($vendor->is_active)
                                    <x-tag class="ml-1.5">Nonaktif</x-tag>
                                @endunless
                                @if ($vendor->address)
                                    <span class="block text-sm text-muted">{{ $vendor->address }}</span>
                                @endif
                            </td>
                            <td data-label="Jenis">{{ $vendor->type->label() }}</td>
                            <td data-label="Kontak">{{ collect([$vendor->contact_name, $vendor->phone])->filter()->join(', ') ?: 'Belum diisi' }}</td>
                            @if ($canManage)
                                <td class="row-actions desk:text-right"><button type="button" class="btn btn-small max-desk:w-full" wire:click="edit({{ $vendor->id }})">Ubah</button></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $vendors->links() }}
        @endif
    </x-panel>

    @if ($canManage)
        <x-dialog name="vendor" :title="$editingId ? 'Ubah vendor' : 'Tambah vendor'">
            <form novalidate wire:submit="save">
                <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                    <x-input label="Nama vendor" name="name" wire:model="name" maxlength="150" field-class="desk:col-span-2" required />
                    <x-select label="Jenis" name="type" wire:model="type" field-class="desk:col-span-2" required>
                        <option value="">Pilih jenis</option>
                        @foreach ($types as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-input label="Nama kontak" name="contact_name" wire:model="contact_name" maxlength="100" optional />
                    <x-input label="Telepon" name="phone" type="tel" wire:model="phone" maxlength="30" optional />
                    <x-input label="Email" name="email" type="email" wire:model="email" maxlength="150" optional />
                    <x-input label="NPWP" name="tax_number" wire:model="tax_number" inputmode="numeric" maxlength="30" optional />
                    <x-input label="Alamat" name="address" wire:model="address" maxlength="255" field-class="desk:col-span-2" optional />
                    <x-input label="Catatan" name="notes" wire:model="notes" maxlength="500" field-class="desk:col-span-2" optional />
                    @if ($editingId)
                        <label class="flex items-center gap-3 desk:col-span-2"><input type="checkbox" role="switch" class="switch" wire:model="is_active"> Bisa dipilih di dokumen baru</label>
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
