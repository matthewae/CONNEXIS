@props(['label', 'name', 'hint' => null, 'optional' => false, 'fieldClass' => '', 'bare' => false])

<x-field :$label :$name :$hint :$optional :$bare :class="$fieldClass">
    <div x-data="dateField()" x-modelable="value" {{ $attributes->whereStartsWith('wire:model') }} class="relative">
        <input
            id="{{ $name }}"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            placeholder="hari/bulan/tahun"
            aria-describedby="{{ $name }}-note"
            @error($name) aria-invalid="true" @enderror
            x-model="text"
            x-on:change="commit()"
            class="control pr-11"
        >
        <button type="button" class="absolute inset-y-0 right-0 grid w-11 place-items-center text-muted" aria-label="Pilih {{ Str::lower($label) }} dari kalender" x-on:click="open()">
            <x-icon name="calendar" />
        </button>
        <input type="date" x-ref="native" tabindex="-1" aria-hidden="true" class="pointer-events-none absolute right-0 bottom-0 size-px opacity-0" :value="isoOrEmpty()" x-on:change.stop="pick($event)">
    </div>
</x-field>
