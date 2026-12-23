@props(['title', 'back' => null, 'backLabel' => 'Kembali'])

<div {{ $attributes->class('mb-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3.5') }}>
    <div class="min-w-0 flex-[1_1_340px]">
        @if ($back)
            <a href="{{ $back }}" class="mb-1.5 inline-flex items-center gap-1 py-1 text-sm text-muted no-underline hover:text-petrol-600">
                <x-icon name="left" size="16" /> {{ $backLabel }}
            </a>
        @endif

        <h1>{{ $title }}</h1>

        @isset($intro)
            <p class="mt-1 max-w-[68ch] text-muted">{{ $intro }}</p>
        @endisset
    </div>

    @isset($actions)
        <div class="flex flex-wrap gap-2 max-desk:w-full max-desk:*:flex-1">{{ $actions }}</div>
    @endisset
</div>
