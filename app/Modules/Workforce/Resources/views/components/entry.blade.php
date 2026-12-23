@props(['entry'])

{{-- What is recorded about one worker on one day, or that nothing is. --}}
@if ($entry === null)
    <span class="text-muted">Belum diisi</span>
@else
    <span class="min-w-0">
        <x-workforce::status :status="$entry->status" />
        @if ($entry->hours() !== '')
            <span class="ml-1 whitespace-nowrap">{{ $entry->hours() }}</span>
        @endif
        @if ($entry->note !== null)
            <span class="mt-0.5 block text-sm break-words text-muted">{{ $entry->note }}</span>
        @endif
    </span>
@endif
