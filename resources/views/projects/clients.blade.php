<div>
    <x-page-head title="Pemberi kerja">
        <x-slot:intro>Pemilik proyek yang namanya tampil di laporan. Mereka tidak mendapat akun.</x-slot:intro>
        @if ($canManage)
            <x-slot:actions><button type="button" class="btn btn-main" wire:click="create"><x-icon name="plus" /> Tambah pemberi kerja</button></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        @if ($clients->isEmpty() && $search === '')
            <x-empty title="Belum ada pemberi kerja">Tambahkan perusahaan atau instansi pemilik proyek sebelum membuat proyek.</x-empty>
        @else
            <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
                <div class="flex-[1_1_180px]">
                    <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari pemberi kerja</label>
                    <input id="search" type="search" wire:model="search" class="control">
                </div>
                <button type="submit" class="btn"><x-icon name="search" /> Cari</button>
            </form>

            @if ($clients->isEmpty())
                <x-empty title="Tidak ada nama yang cocok">Periksa ejaannya atau kosongkan pencarian.</x-empty>
            @else
                <table class="data-table">
                    <thead><tr><th>Nama</th><th>Jenis</th><th>Kontak</th><th>Proyek</th>@if ($canManage)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
                    <tbody>
                        @foreach ($clients as $client)
                            <tr wire:key="client-{{ $client->id }}">
                                <td>
                                    <span style="font-weight: 600">{{ $client->name }}</span>
                                    @if ($client->address)
                                        <span class="block text-sm text-muted">{{ $client->address }}</span>
                                    @endif
                                </td>
                                <td data-label="Jenis">{{ $client->type->label() }}</td>
                                <td data-label="Kontak">{{ collect([$client->contact_name, $client->phone])->filter()->join(', ') ?: 'Belum diisi' }}</td>
                                <td data-label="Proyek">{{ $client->projects_count }}</td>
                                @if ($canManage)
                                    <td class="row-actions">
                                        <span class="flex justify-end gap-2 max-desk:*:flex-1">
                                            <button type="button" class="btn btn-small" wire:click="edit({{ $client->id }})">Ubah</button>
                                            @if ($client->projects_count === 0)
                                                <button type="button" class="btn btn-small" x-on:click="$dispatch('confirm', {
                                                    title: @js("Hapus {$client->name}?"),
                                                    message: 'Data ini belum dipakai proyek mana pun, jadi aman dihapus.',
                                                    action: 'Hapus',
                                                    run: () => $wire.delete({{ $client->id }}),
                                                })">Hapus</button>
                                            @endif
                                        </span>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $clients->links() }}
            @endif
        @endif
    </x-panel>

    @if ($canManage)
        <x-dialog name="client" :title="$editingId ? 'Ubah pemberi kerja' : 'Tambah pemberi kerja'">
            <form novalidate wire:submit="save">
                <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                    <x-input label="Nama perusahaan atau instansi" name="name" wire:model="name" maxlength="150" field-class="desk:col-span-2" required />
                    <x-select label="Jenis" name="type" wire:model="type" field-class="desk:col-span-2" required>
                        <option value="">Pilih jenis</option>
                        @foreach ($types as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-input label="Nama kontak" name="contact_name" wire:model="contact_name" maxlength="100" optional />
                    <x-input label="Telepon" name="phone" type="tel" wire:model="phone" maxlength="30" optional />
                    <x-input label="Email" name="email" type="email" wire:model="email" maxlength="150" field-class="desk:col-span-2" optional />
                    <x-input label="Alamat" name="address" wire:model="address" maxlength="255" field-class="desk:col-span-2" optional />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
