@props(['project'])

<button
    type="button"
    x-data
    x-on:click="$dispatch('open-dialog', { name: 'switcher' })"
    {{ $attributes->class('flex w-full items-center gap-2 rounded-control border border-petrol-700 bg-petrol-950 px-2.5 py-[9px] text-left leading-tight text-white') }}
>
    <span class="min-w-0 flex-1">
        <span class="line-clamp-2">{{ $project?->name ?? 'Pilih proyek' }}</span>
        @if ($project)
            <small class="mt-0.5 line-clamp-2 text-xs text-[#a9c4c1]">{{ collect([$project->code, $project->folder?->name])->filter()->join(', ') }}</small>
        @endif
    </span>
    <span class="sr-only">Ganti proyek</span>
    <x-icon name="updown" />
</button>
