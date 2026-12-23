@props(['projectLinks', 'companyLinks', 'project'])

@php
    // Two tabs for the company, up to two for the open project, and the full menu.
    $tabs = [...array_slice($companyLinks, 0, 2), ...array_slice($projectLinks, 0, 2)];
    $waiting = collect($companyLinks)->sum('waiting');
@endphp

<nav aria-label="Menu ponsel" class="on-dark fixed inset-x-0 bottom-0 z-10 grid auto-cols-fr grid-flow-col bg-petrol-900 px-1.5 pt-1.5 pb-[calc(6px+env(safe-area-inset-bottom))] desk:hidden">
    @foreach ($tabs as $link)
        <a href="{{ $link->url }}" class="tab-link" @if ($link->isCurrent) aria-current="page" @endif>
            <x-icon :name="$link->icon" />
            <span class="max-w-full truncate">{{ Str::of($link->label)->replace(['Semua proyek', 'Ringkasan proyek', 'Permintaan barang'], ['Proyek', 'Ringkasan', 'Permintaan']) }}</span>
        </a>
    @endforeach

    <button type="button" class="tab-link" x-data x-on:click="$dispatch('open-dialog', { name: 'menu' })">
        <span class="relative"><x-icon name="menu" />@if ($waiting > 0)<i class="absolute -top-0.5 -right-1.5 size-2.5 rounded-full bg-safety"></i><span class="sr-only">Ada yang menunggu.</span>@endif</span>
        Menu
    </button>
</nav>
