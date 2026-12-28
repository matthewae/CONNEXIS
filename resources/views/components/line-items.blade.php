@props(['source' => '', 'options' => null, 'id' => 'item_id', 'blank' => [], 'label' => 'Tambah barang', 'groupLabel' => 'Kategori', 'empty' => 'Belum ada barang. Cari di kolom di atas, lalu isi jumlahnya.', 'columns' => '', 'rowLabel' => 'Baris'])

{{--
    Rows of a transaction, stored in the Livewire property "lines". Alpine draws them, so typing sends no requests.
    The slot holds the fields of one row and can use: line, index, fact(line), unit(line).
    Without "options", people type every row themselves and a button adds the next one.
--}}
<div wire:ignore x-data="lineItems({ source: @js($source), id: @js($id), blank: @js((object) $blank) })">
    @if ($options !== null)
        <script type="application/json" id="{{ $source }}">@json($options)</script>

        <div class="border-b border-line-soft p-[18px]" x-on:item-chosen="add($event.detail)">
            <x-item-picker :$source :$label :$groupLabel />
        </div>
    @endif

    <p x-show="!lines.length" class="px-[18px] py-6 text-center text-muted">{{ $empty }}</p>

    <ol x-cloak x-show="lines.length">
        <template x-for="(line, index) in lines" :key="line.key">
            <li :data-row="index" class="border-b border-line-soft px-[18px] py-4 last:border-b-0">
                <div class="mb-2.5 flex items-start justify-between gap-3">
                    @if ($options !== null)
                        <div class="min-w-0">
                            <p class="break-words" style="font-weight: 640" x-text="fact(line).name"></p>
                            <p class="text-sm break-words text-muted" x-text="[fact(line).code, fact(line).detail].filter(Boolean).join(', ')"></p>
                            <p class="text-sm break-words text-muted" x-show="fact(line).remaining" x-text="`${fact(line).group}. Masih boleh dibeli ${fact(line).remaining}.`"></p>
                        </div>
                        <button type="button" class="btn btn-plain btn-small -mt-1 -mr-2" x-on:click="remove(index)" :aria-label="`Hapus ${fact(line).name}`"><x-icon name="close" /></button>
                    @else
                        <p style="font-weight: 640" x-text="`{{ $rowLabel }} ${index + 1}`"></p>
                        <button type="button" class="btn btn-plain btn-small -mt-1 -mr-2" x-show="lines.length > 1" x-on:click="remove(index)" :aria-label="`Hapus {{ mb_strtolower($rowLabel) }} ${index + 1}`"><x-icon name="close" /></button>
                    @endif
                </div>
                <div class="grid grid-cols-2 items-start gap-3 {{ $columns }}">{{ $slot }}</div>
            </li>
        </template>
    </ol>

    @if ($options === null)
        <p class="border-t border-line-soft px-[18px] py-3.5"><button type="button" class="btn" x-on:click="addBlank()"><x-icon name="plus" /> {{ $label }}</button></p>
    @endif

    {{ $footer ?? '' }}
</div>
