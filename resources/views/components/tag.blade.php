@props(['tone' => 'flat'])

@php
    $tones = [
        'good' => 'bg-good-wash text-good',
        'bad' => 'bg-bad-wash text-bad-ink',
        'wait' => 'bg-safety-wash text-safety-ink',
        'flat' => 'bg-line-soft text-ink',
    ];
@endphp

<span {{ $attributes->class(['tag', $tones[$tone]]) }}>{{ $slot }}</span>
