@props(['title'])

<div {{ $attributes->class('px-5 py-12 text-center') }}>
    <p style="font-weight: 640">{{ $title }}</p>
    <div class="mx-auto mt-1 max-w-[52ch] text-muted">{{ $slot }}</div>
    @isset($actions)
        <div class="mt-4 flex flex-wrap justify-center gap-2">{{ $actions }}</div>
    @endisset
</div>
