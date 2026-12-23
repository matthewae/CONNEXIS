@props(['title', 'heading'])

<x-layouts.base :$title>
    <div class="grid min-h-dvh max-desk:grid-rows-[auto_1fr] desk:grid-cols-[minmax(0,1fr)_minmax(440px,46%)]">
        <div class="on-dark relative overflow-hidden bg-petrol-900 px-5 pt-6 pb-44 text-white desk:p-10">
            <x-logo />
            <p class="mt-10 max-w-[17ch] text-[clamp(26px,3.4vw,44px)] leading-[1.12] max-desk:hidden" style="font-weight: 680; font-stretch: 112%; letter-spacing: -0.015em">Material, tenaga kerja, alat, dan angkutan dalam satu catatan.</p>
            <x-elevation class="absolute inset-x-0 bottom-0 w-full" />
        </div>

        <main class="flex justify-center bg-white px-5 py-9 desk:items-center desk:px-14">
            <div class="w-full max-w-[380px]">
                <h1 class="mb-1">{{ $heading }}</h1>
                {{ $slot }}
            </div>
        </main>
    </div>
</x-layouts.base>
