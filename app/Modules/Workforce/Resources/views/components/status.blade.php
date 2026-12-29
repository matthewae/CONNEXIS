@props(['status'])

<x-tag :tone="$status->tone()" {{ $attributes }}>{{ $status->label() }}</x-tag>
