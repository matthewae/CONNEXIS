@props(['projectLinks', 'companyLinks'])

@if ($projectLinks !== [])
    <nav aria-label="Menu proyek" class="mb-4 border-b border-petrol-700 pb-3">
        @foreach ($projectLinks as $link)
            <x-nav.link :$link />
        @endforeach
    </nav>
@endif

<nav aria-label="Menu utama">
    @foreach ($companyLinks as $link)
        <x-nav.link :$link />
    @endforeach
</nav>
