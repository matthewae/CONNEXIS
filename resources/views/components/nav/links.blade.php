@props(['projectLinks', 'companyLinks'])

@if ($projectLinks !== [])
    <nav aria-label="Menu proyek" class="mb-4 border-b border-petrol-700 pb-3">
        @foreach ($projectLinks as $link)
            <x-nav.link :$link />
        @endforeach
    </nav>
@endif

<nav aria-label="Menu utama">
    @php($section = null)
    @foreach ($companyLinks as $link)
        @if ($link->section !== $section)
            @php($section = $link->section)
            <p class="mt-3.5 mb-1 px-2.5 text-xs text-[#a9c4c1]" style="font-weight: 560">{{ $section }}</p>
        @endif
        <x-nav.link :$link />
    @endforeach
</nav>
