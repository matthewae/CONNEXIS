@props(['label', 'name', 'accept', 'maxBytes', 'hint' => null, 'fieldClass' => ''])

{{-- Uploads into the Livewire property with the same name. Listen to "file-busy" to disable the submit button meanwhile. --}}
@php($limit = App\Core\Support\IndonesianNumber::format(round($maxBytes / 1024 / 1024, 1), 1))

<x-field :$label :$name :hint="trim($hint.' Paling besar '.$limit.' MB. Foto diperkecil dengan sendirinya.')" :class="$fieldClass">
    <div x-data="fileField(@js($name), {{ $maxBytes }})" wire:ignore>
        <input
            id="{{ $name }}"
            type="file"
            accept="{{ $accept }}"
            aria-describedby="{{ $name }}-note"
            x-on:change="choose($event)"
            class="control file:mr-3 file:rounded file:border-0 file:bg-petrol-100 file:px-3 file:py-1 file:text-petrol-900"
        >
        <div aria-live="polite" class="text-sm">
            <p x-cloak x-show="state === 'preparing'" class="mt-1.5 text-muted">Menyiapkan berkas</p>
            <div x-cloak x-show="state === 'uploading'" class="mt-1.5">
                <div class="h-1.5 overflow-hidden rounded-full bg-line-soft"><div class="h-full bg-petrol-600" :style="`width: ${progress}%`"></div></div>
                <p class="mt-1 text-muted">Mengunggah <span x-text="progress"></span>%</p>
            </div>
            <p x-cloak x-show="state === 'done'" class="mt-1.5 text-good" style="font-weight: 560">Siap disimpan: <span x-text="label"></span></p>
            <p x-cloak x-show="problem" class="mt-1.5 text-bad" style="font-weight: 560" x-text="problem"></p>
        </div>
    </div>
</x-field>
