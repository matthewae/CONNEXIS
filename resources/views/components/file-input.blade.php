@props(['label', 'name', 'accept', 'maxBytes', 'hint' => null, 'fieldClass' => ''])

{{-- Uploads into the Livewire property with the same name. Listen to "file-busy" to disable the submit button meanwhile. --}}
@php($limit = App\Core\Support\IndonesianNumber::fileSize($maxBytes))

<x-field :$label :$name :hint="trim($hint.' Paling besar '.$limit.'. Foto diperkecil dengan sendirinya.')" :class="$fieldClass">
    <div x-data="fileField(@js($name), {{ $maxBytes }})" x-on:request-failed.window="lose()" wire:ignore>
        {{-- Browsers label their own file button in the language of the device, so it is hidden behind this one. --}}
        <input id="{{ $name }}" type="file" x-ref="chooser" accept="{{ $accept }}" aria-describedby="{{ $name }}-note" x-on:change="choose($event)" class="peer sr-only">
        <div class="flex items-center gap-3 rounded-control border border-dashed border-line-strong bg-petrol-50 p-2 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-petrol-600">
            <label for="{{ $name }}" class="btn shrink-0 cursor-pointer"><x-icon name="upload" /> Pilih berkas</label>
            <span class="min-w-0 text-sm break-words" :class="state === 'done' ? 'text-good' : 'text-muted'" x-text="label"></span>
        </div>
        <div aria-live="polite" class="text-sm">
            <p x-cloak x-show="state === 'preparing'" class="mt-1.5 text-muted">Menyiapkan berkas</p>
            <div x-cloak x-show="state === 'uploading'" class="mt-1.5">
                <div class="h-1.5 overflow-hidden rounded-full bg-line-soft"><div class="h-full bg-petrol-600" :style="`width: ${progress}%`"></div></div>
                <p class="mt-1 text-muted">Mengunggah <span x-text="progress"></span>%</p>
            </div>
            <p x-cloak x-show="state === 'done'" class="mt-1.5 text-good">Berkas siap disimpan.</p>
            <p x-cloak x-show="problem" class="mt-1.5 text-bad" style="font-weight: 560" x-text="problem"></p>
        </div>
    </div>
</x-field>
