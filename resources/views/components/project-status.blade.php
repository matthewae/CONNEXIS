@props(['status'])

@php
    $tone = match ($status) {
        App\Core\Projects\ProjectStatus::Active => 'good',
        App\Core\Projects\ProjectStatus::Cancelled => 'bad',
        default => 'flat',
    };
@endphp

<x-tag :$tone>{{ $status->label() }}</x-tag>
