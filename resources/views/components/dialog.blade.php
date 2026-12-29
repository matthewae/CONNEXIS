@props(['name', 'title'])

{{-- Open with $dispatch('open-dialog', { name: '...' }) from Alpine or $this->dispatch('open-dialog', name: '...') from Livewire. --}}
<dialog
    wire:ignore.self
    x-data
    x-on:open-dialog.window="$event.detail.name === @js($name) && $el.showModal()"
    x-on:close-dialog.window="$event.detail.name === @js($name) && $el.close()"
    x-on:click.self="$el.close()"
    aria-labelledby="{{ $name }}-title"
    {{ $attributes->class('w-[min(520px,calc(100vw-28px))] rounded-panel p-0 text-ink shadow-[0_18px_60px_rgb(10_43_43/0.35)]') }}
>
    <header class="flex items-center justify-between gap-3 border-b border-line-soft px-[18px] py-3">
        <h2 id="{{ $name }}-title">{{ $title }}</h2>
        <button type="button" class="btn btn-plain btn-small -mr-2" aria-label="Tutup" x-on:click="$el.closest('dialog').close()"><x-icon name="close" /></button>
    </header>

    {{ $slot }}
</dialog>
