@props(['source', 'label' => 'Tambah barang', 'placeholder' => 'Ketik nama, kode, atau ukuran', 'groupLabel' => 'Kategori'])

{{-- Searches in the JSON script tag with the id {source} and dispatches "item-chosen". Typing sends no requests. --}}
<div x-data="itemPicker(@js($source))" x-on:click.outside="close()" class="grid gap-3 desk:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <div class="relative">
        <label for="{{ $source }}-search" class="mb-1 block text-sm text-muted" style="font-weight: 560">{{ $label }}</label>
        <div class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-0 grid w-10 place-items-center text-muted"><x-icon name="search" size="18" /></span>
            <input
                id="{{ $source }}-search"
                type="text"
                role="combobox"
                autocomplete="off"
                enterkeyhint="done"
                aria-autocomplete="list"
                aria-controls="{{ $source }}-list"
                :aria-expanded="isOpen"
                :aria-activedescendant="isOpen && shown.length ? `{{ $source }}-option-${active}` : null"
                placeholder="{{ $placeholder }}"
                class="control pl-10"
                x-model="query"
                x-on:focus="open()"
                x-on:click="open()"
                x-on:input="open()"
                x-on:keydown.down.prevent="move(1)"
                x-on:keydown.up.prevent="move(-1)"
                x-on:keydown.enter.prevent="isOpen && choose(shown[active])"
                x-on:keydown.escape="close()"
                x-on:keydown.tab="close()"
            >
        </div>
        <ul id="{{ $source }}-list" role="listbox" aria-label="{{ $label }}" x-cloak x-show="isOpen" class="absolute inset-x-0 z-20 mt-1 max-h-[320px] overflow-y-auto rounded-control border border-line-strong bg-white shadow-[0_12px_32px_rgb(10_43_43/0.18)]">
            <template x-for="(option, index) in shown" :key="option.id">
                <li
                    role="option"
                    :id="`{{ $source }}-option-${index}`"
                    :aria-selected="index === active"
                    x-on:mousemove="active = index"
                    x-on:click="choose(option)"
                    class="flex cursor-pointer items-start justify-between gap-3 border-b border-line-soft px-3 py-2.5 last:border-b-0"
                    :class="index === active && 'bg-petrol-100'"
                >
                    <span class="min-w-0">
                        <span class="block break-words" style="font-weight: 600" x-text="option.name"></span>
                        <span class="block text-sm break-words text-muted" x-text="[option.code, option.detail].filter(Boolean).join(', ')"></span>
                        <span class="block text-sm break-words text-muted" x-show="option.remaining" x-text="option.group"></span>
                    </span>
                    <span class="shrink-0 text-sm text-muted" x-text="isUsed(option.id) ? 'Sudah dipilih' : (option.remaining ?? option.units[0]?.symbol)"></span>
                </li>
            </template>
            <li x-show="!found.length" class="px-3 py-3 text-muted">Tidak ada yang cocok. Coba kata yang lebih pendek.</li>
            <li x-show="found.length > shown.length" class="px-3 py-2.5 text-sm text-muted" x-text="`${found.length - shown.length} lagi. Ketik lebih lengkap untuk mempersempit.`"></li>
        </ul>
    </div>
    <div>
        <label for="{{ $source }}-group" class="mb-1 block text-sm text-muted" style="font-weight: 560">{{ $groupLabel }}</label>
        <select id="{{ $source }}-group" x-model="group" x-on:change="open()" class="control">
            <option value="">Semua</option>
            <template x-for="name in groups" :key="name"><option :value="name" x-text="name"></option></template>
        </select>
    </div>
</div>
