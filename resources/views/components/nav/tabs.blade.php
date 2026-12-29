@props(['project' => null])

@php($tabs = app(App\Core\Navigation\Navigation::class)->settingsTabs(auth()->user(), $project))

@if ($tabs !== [])
    {{-- Livewire updates run on another address, where no tab would be the current one. --}}
    <nav wire:ignore aria-label="Bagian pengaturan" class="mb-5 flex gap-5 overflow-x-auto border-b border-line">
        @foreach ($tabs as $tab)
            <a href="{{ $tab->url }}" class="-mb-px border-b-2 px-0.5 py-2.5 whitespace-nowrap no-underline {{ $tab->isCurrent ? 'border-petrol-600 text-petrol-600' : 'border-transparent text-muted hover:text-ink' }}" style="font-weight: 600" @if ($tab->isCurrent) aria-current="page" @endif>{{ $tab->label }}</a>
        @endforeach
    </nav>
@endif
