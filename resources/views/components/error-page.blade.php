@props(['title'])

{{-- Error pages use no database, so they work even when the database is the problem. --}}
<x-layouts.base :$title>
    <main class="grid min-h-dvh place-items-center px-5">
        <div class="max-w-[46ch]">
            <x-logo class="mb-8 text-petrol-900" />
            <h1 class="mb-2">{{ $title }}</h1>
            <div class="text-muted">{{ $slot }}</div>
            <div class="mt-6 flex flex-wrap gap-2">{{ $actions ?? '' }}</div>
        </div>
    </main>
</x-layouts.base>
