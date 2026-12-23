@props(['title' => null])

<section {{ $attributes->class('panel') }}>
    @if ($title)
        <header class="panel-head">
            <h2>{{ $title }}</h2>
            {{ $aside ?? '' }}
        </header>
    @endif

    {{ $slot }}
</section>
