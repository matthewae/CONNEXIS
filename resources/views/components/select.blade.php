@props(['label', 'name', 'hint' => null, 'optional' => false, 'fieldClass' => ''])

<x-field :$label :$name :$hint :$optional :class="$fieldClass">
    <select
        id="{{ $name }}"
        name="{{ $name }}"
        aria-describedby="{{ $name }}-note"
        @error($name) aria-invalid="true" @enderror
        {{ $attributes->class('control') }}
    >
        {{ $slot }}
    </select>
</x-field>
