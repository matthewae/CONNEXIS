@props(['link'])

<a href="{{ $link->url }}" class="nav-link" @if ($link->isCurrent) aria-current="page" @endif>
    <x-icon :name="$link->icon" />
    <span class="min-w-0 flex-1">{{ $link->label }}</span>
    @if ($link->unread > 0)
        <span class="nav-count bg-petrol-200! text-petrol-950!">{{ $link->unread > 99 ? '99+' : $link->unread }}<span class="sr-only"> belum dibaca</span></span>
    @elseif ($link->waiting > 0)
        <span class="nav-count">{{ $link->waiting > 99 ? '99+' : $link->waiting }}<span class="sr-only"> menunggu</span></span>
    @endif
</a>
