@props(['user'])

<div {{ $attributes->class('flex items-center gap-1 leading-tight') }}>
    <a href="{{ route('account') }}" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-control p-2 text-inherit no-underline hover:bg-petrol-800" title="Akun saya">
        <span class="grid size-[34px] shrink-0 place-items-center rounded-full bg-[#d5e4e2] text-petrol-900" style="font-weight: 700" aria-hidden="true">{{ $user->initials() }}</span>
        <span class="min-w-0">
            <span class="block truncate">{{ $user->name }}</span>
            <small class="block truncate text-xs text-[#a9c4c1]">Akun saya</small>
        </span>
    </a>
    <form method="post" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="grid size-10 place-items-center rounded-control hover:bg-petrol-800 hover:text-white" aria-label="Keluar" title="Keluar"><x-icon name="exit" /></button>
    </form>
</div>
