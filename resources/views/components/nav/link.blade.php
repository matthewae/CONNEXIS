@props(['link'])

<a href="{{ $link->url }}" class="nav-link" @if ($link->isCurrent) aria-current="page" @endif>
    <x-icon :name="$link->icon" />
    {{ $link->label }}
</a>
