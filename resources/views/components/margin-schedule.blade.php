@props(['entries', 'canManage'])

@foreach ($entries as $entry)
    <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
        <span>Mulai {{ $entry->effective_from->translatedFormat('j M Y') }}: <b>{{ $entry->describe() }}</b></span>
        @if ($canManage)
            <button type="button" class="link" x-on:click="$dispatch('confirm', {
                title: 'Batalkan jadwal perubahan?',
                message: 'Margin tetap memakai nilai yang sekarang.',
                action: 'Batalkan jadwal',
                run: () => $wire.cancel({{ $entry->id }}),
            })">Batalkan</button>
        @endif
    </p>
@endforeach
