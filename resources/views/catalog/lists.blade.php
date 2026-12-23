<div>
    <x-page-head title="Kategori dan satuan" :back="route('catalog.index')" back-label="Katalog barang" />

    <div class="grid items-start gap-5 wide:grid-cols-2">
        <x-panel title="Kategori barang">
            @if ($canManage)
                <x-slot:aside><button type="button" class="btn btn-small" wire:click="createCategory"><x-icon name="plus" /> Tambah kategori</button></x-slot:aside>
            @endif

            @if ($categories->isEmpty())
                <x-empty title="Belum ada kategori">Kategori mengelompokkan barang, dan margin bisa diatur per kategori.</x-empty>
            @else
                <table class="data-table">
                    <thead><tr><th>Nama</th><th>Jenis</th><th>Barang</th>@if ($canManage)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead>
                    <tbody>
                        @foreach ($categories as $category)
                            <tr wire:key="category-{{ $category->id }}">
                                <td style="font-weight: 600">{{ $category->name }}</td>
                                <td data-label="Jenis">{{ $category->kind->label() }}</td>
                                <td data-label="Barang">{{ $category->items_count }}</td>
                                @if ($canManage)
                                    <td class="row-actions">
                                        <span class="flex justify-end gap-2 max-desk:*:flex-1">
                                            <button type="button" class="btn btn-small" wire:click="editCategory({{ $category->id }})">Ubah</button>
                                            @if ($category->items_count === 0)
                                                <button type="button" class="btn btn-small" x-on:click="$dispatch('confirm', {
                                                    title: @js("Hapus kategori {$category->name}?"),
                                                    message: 'Kategori ini belum dipakai barang mana pun.',
                                                    action: 'Hapus',
                                                    run: () => $wire.deleteCategory({{ $category->id }}),
                                                })">Hapus</button>
                                            @endif
                                        </span>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-panel>

        <x-panel title="Satuan">
            @if ($canManage)
                <x-slot:aside><button type="button" class="btn btn-small" wire:click="createUnit"><x-icon name="plus" /> Tambah satuan</button></x-slot:aside>
            @endif
            <ul class="grid desk:grid-cols-2">
                @foreach ($units as $unit)
                    <li wire:key="unit-{{ $unit->id }}" class="flex min-h-[52px] items-center justify-between gap-3 border-b border-line-soft px-[18px] py-2">
                        <span><b style="font-weight: 640">{{ $unit->symbol }}</b> <span class="text-sm text-muted">{{ $unit->name === Str::ucfirst($unit->symbol) ? '' : $unit->name }}</span></span>
                        @if ($canManage)
                            <span class="flex gap-1">
                                <button type="button" class="link text-sm" wire:click="editUnit({{ $unit->id }})" aria-label="Ubah satuan {{ $unit->symbol }}">Ubah</button>
                                @if ($unit->items_count + $unit->conversions_count === 0)
                                    <button type="button" class="link ml-2 text-sm" aria-label="Hapus satuan {{ $unit->symbol }}" x-on:click="$dispatch('confirm', {
                                        title: @js("Hapus satuan {$unit->symbol}?"),
                                        message: 'Satuan ini belum dipakai barang mana pun.',
                                        action: 'Hapus',
                                        run: () => $wire.deleteUnit({{ $unit->id }}),
                                    })">Hapus</button>
                                @endif
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-panel>
    </div>

    @if ($canManage)
        <x-dialog name="category" :title="$editingId ? 'Ubah kategori' : 'Tambah kategori'">
            <form novalidate wire:submit="saveCategory">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Nama kategori" name="name" wire:model="name" maxlength="100" placeholder="Besi beton" />
                    <x-select label="Jenis" name="kind" wire:model="kind">
                        <option value="">Pilih jenis</option>
                        @foreach ($kinds as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-select>
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="saveCategory">Simpan</button>
                </footer>
            </form>
        </x-dialog>

        <x-dialog name="unit" :title="$editingId ? 'Ubah satuan' : 'Tambah satuan'">
            <form novalidate wire:submit="saveUnit">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Simbol" name="symbol" wire:model="symbol" maxlength="20" placeholder="m³" />
                    <x-input label="Nama lengkap" name="name" wire:model="name" maxlength="60" placeholder="Meter kubik" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="saveUnit">Simpan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
