@props(['label', 'name', 'hint' => null, 'bag' => 'default'])

<x-field :$label :$name :$hint :$bag>
    <div class="relative" x-data="{ visible: false }">
        <input
            id="{{ $name }}"
            name="{{ $name }}"
            type="password"
            :type="visible ? 'text' : 'password'"
            aria-describedby="{{ $name }}-note"
            @if ($errors->getBag($bag)->has($name)) aria-invalid="true" @endif
            {{ $attributes->class('control pr-24') }}
        >
        <button type="button" class="absolute inset-y-0 right-0 px-3 text-sm text-petrol-600" style="font-weight: 600" x-on:click="visible = ! visible" x-text="visible ? 'Sembunyikan' : 'Lihat'" x-cloak></button>
    </div>
</x-field>
