@props(['title' => null])

<x-layouts.base :$title>
    <a href="#isi" class="btn fixed top-2 left-2 z-30 -translate-y-20 focus:translate-y-0">Langsung ke isi</a>

    <div class="min-h-dvh desk:grid desk:grid-cols-[236px_minmax(0,1fr)]">
        <aside class="on-dark sticky top-0 hidden h-dvh flex-col overflow-y-auto bg-petrol-900 px-3 pt-[18px] pb-3.5 text-[#d5e4e2] desk:flex">
            <a href="{{ route('home') }}" class="px-2 pb-4 text-white no-underline"><x-logo /></a>

            @if ($navProjects->isNotEmpty())
                <x-nav.switcher-button :project="$navProject" class="mb-4" />
            @endif

            <x-nav.links :$projectLinks :$companyLinks />
            <x-nav.user :user="$navUser" class="mt-auto border-t border-petrol-700 pt-3" />
        </aside>

        <main id="isi" class="w-full max-w-[1360px] min-w-0 px-3.5 pt-3.5 pb-28 desk:px-[30px] desk:pt-[22px] desk:pb-16">
            <div class="mb-3.5 flex items-center justify-between gap-3 desk:hidden">
                @if ($navProject)
                    <button type="button" class="flex min-h-11 min-w-0 items-center gap-2 text-left" x-data x-on:click="$dispatch('open-dialog', { name: 'switcher' })">
                        <span class="min-w-0 leading-tight" style="font-weight: 640">
                            <span class="block truncate">{{ $navProject->name }}</span>
                            <small class="block truncate text-sm font-normal text-muted">{{ collect([$navProject->code, $navProject->folder?->name])->filter()->join(', ') }}</small>
                        </span>
                        <x-icon name="updown" class="text-muted" />
                        <span class="sr-only">Ganti proyek</span>
                    </button>
                @else
                    <x-logo class="text-petrol-900" />
                @endif

                <a href="{{ route('notifications.index') }}" class="relative ml-auto grid size-11 shrink-0 place-items-center rounded-full text-petrol-900" aria-label="Notifikasi{{ $unreadCount > 0 ? ", {$unreadCount} belum dibaca" : '' }}">
                    <x-icon name="bell" size="23" />
                    @if ($unreadCount > 0)
                        <span class="absolute top-0.5 right-0 rounded-full bg-petrol-600 px-1.5 text-xs leading-5 text-white" style="font-weight: 700" aria-hidden="true">{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
                    @endif
                </a>
                <a href="{{ route('account') }}" class="grid size-11 shrink-0 place-items-center rounded-full bg-petrol-100 text-petrol-900 no-underline" style="font-weight: 700" aria-label="Akun saya ({{ $navUser->initials() }})">{{ $navUser->initials() }}</a>
            </div>

            {{ $slot }}
        </main>
    </div>

    <x-nav.tab-bar :$projectLinks :$companyLinks :project="$navProject" />

    <x-dialog name="menu" title="Menu">
        <div class="on-dark bg-petrol-900 px-3 py-4 text-[#d5e4e2]">
            <x-nav.links :$projectLinks :$companyLinks />
            <x-nav.user :user="$navUser" class="mt-4 border-t border-petrol-700 pt-3" />
        </div>
    </x-dialog>

    <x-dialog name="switcher" title="Pilih proyek">
        <ul class="rows">
            @foreach ($navProjects as $group)
                @if ($group->folder)
                    <li class="flex items-center gap-2.5 bg-[#f7f9f9] py-2! text-sm text-muted" style="font-weight: 600"><x-icon name="folder" size="17" /> <span class="min-w-0 break-words">{{ $group->folder->name }}</span></li>
                @endif
                @foreach ($group->projects as $project)
                    <li class="p-0!">
                        <a href="{{ route('projects.show', $project) }}" @class(['flex items-center gap-3 py-3 pr-[18px] text-ink no-underline hover:bg-petrol-50', $group->folder ? 'pl-[45px]' : 'pl-[18px]']) @if ($navProject?->is($project)) aria-current="true" @endif>
                            <span class="min-w-0 flex-1">
                                <span class="block" style="font-weight: 600">{{ $project->name }}</span>
                                <small class="text-sm text-muted">{{ $project->code }}</small>
                            </span>
                            @if ($navProject?->is($project))
                                <x-icon name="check" class="text-petrol-600" />
                            @endif
                        </a>
                    </li>
                @endforeach
            @endforeach
        </ul>
        <div class="border-t border-line-soft px-[18px] py-3">
            <a href="{{ route('projects.index') }}" class="link">Lihat semua proyek</a>
        </div>
    </x-dialog>

    <x-confirm-dialog />
    <x-toast />
</x-layouts.base>
