@props(['unit'])

{{-- The status of a unit with whoever has it, and a warning when it should have come back. --}}
<span {{ $attributes->class('min-w-0') }}>
    <x-tag :tone="$unit->status->tone()">{{ $unit->status->label() }}</x-tag>
    @if ($unit->holder_name)
        <span class="mt-0.5 block text-sm break-words text-muted">{{ $unit->holder_name }}@if ($unit->due_on && ! $unit->isOverdue()), sampai {{ $unit->due_on->translatedFormat('j M Y') }}@endif</span>
    @endif
    @if ($unit->isOverdue())
        <span class="flag block text-sm">Seharusnya kembali {{ $unit->due_on->translatedFormat('j M Y') }}</span>
    @endif
</span>
