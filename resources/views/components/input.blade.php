@props(['label', 'name', 'hint' => null, 'optional' => false, 'type' => 'text', 'fieldClass' => ''])

<x-field :$label :$name :$hint :$optional :class="$fieldClass">
    <input
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        aria-describedby="{{ $name }}-note"
        @error($name) aria-invalid="true" @enderror
        {{ $attributes->class('control') }}
    >
</x-field>
