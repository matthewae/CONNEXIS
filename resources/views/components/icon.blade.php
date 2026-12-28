@props(['name', 'size' => 19])

@php
    $paths = [
        'home' => '<path d="M4 11l8-7 8 7v9h-5v-6H9v6H4z"/>',
        'cube' => '<path d="M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8"/>',
        'package' => '<path d="M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8M8 6l8 4"/>',
        'clipboard' => '<path d="M8 5H6v16h12V5h-2M9 3h6v4H9zM9 12h6M9 16h4"/>',
        'warehouse' => '<path d="M3 20V9l9-5 9 5v11M7 20v-8h10v8M7 16h10"/>',
        'hard-hat' => '<path d="M3 17h18M5 17v-2a7 7 0 0114 0v2M10 8.300V5.500h4v2.800M10 8v5M14 8v5"/>',
        'excavator' => '<path d="M14.500 6.500a4 4 0 015-1l-2.700 2.700 1 2 2 .100 1.200-2.300a4 4 0 01-5.500 4.700L8 20.200A2.500 2.500 0 014.300 16.500l7.500-7.500a4 4 0 012.700-2.500z"/>',
        'truck' => '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7z"/><circle cx="7.500" cy="17.500" r="2"/><circle cx="17" cy="17.500" r="2"/>',
        'people' => '<circle cx="9" cy="9" r="3.200"/><path d="M3 20c0-3.300 2.700-5.500 6-5.500s6 2.200 6 5.500M16 6.200a3 3 0 010 5.600M17.500 14.800c2.100.700 3.500 2.600 3.500 5.200"/>',
        'crane' => '<path d="M6 21V4M3 21h6M4 4h16M6 4l3 4M16 4v7M14 11h4v3h-4zM6 9h2M6 14h2"/>',
        'building' => '<path d="M5 21V4h9v17M14 9h5v12M3 21h18M8 8h3M8 12h3M8 16h3"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l8-8M16 7l3 3"/>',
        'sliders' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'updown' => '<path d="M8 10l4-4 4 4M8 14l4 4 4-4"/>',
        'left' => '<path d="M15 6l-6 6 6 6"/>',
        'right' => '<path d="M9 6l6 6-6 6"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'calendar' => '<path d="M4 6h16v14H4zM4 10h16M8 3v4M16 3v4"/>',
        'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 7.500V12l3 2"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="M16 16l4 4"/>',
        'exit' => '<path d="M14 4H5v16h9M10 12h11M17 8l4 4-4 4"/>',
        'copy' => '<path d="M9 9h11v11H9zM5 15H4V4h11v1"/>',
        'check' => '<path d="M5 12.500l4.500 4.500L19 7.500"/>',
        'history' => '<path d="M4 12a8 8 0 108-8 8 8 0 00-6.500 3.300M4 4v4h4M12 8v4.500l3 1.800"/>',
        'bell' => '<path d="M6 16V11a6 6 0 0112 0v5l1.500 2h-15zM10 20.500h4"/>',
        'file' => '<path d="M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6"/>',
        'stamp' => '<path d="M9 13V9.500a3.500 3.500 0 116 0V13M5 17v-1.500A2.500 2.500 0 017.500 13h9a2.500 2.500 0 012.500 2.500V17zM5 20.500h14"/>',
        'cart' => '<path d="M3 4h2.500l2.200 11h10.300l2-8H6.300"/><circle cx="9" cy="19" r="1.500"/><circle cx="17" cy="19" r="1.500"/>',
        'print' => '<path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z"/>',
        'store' => '<path d="M4 10v10h16V10M3 10l2-6h14l2 6zM9 20v-6h6v6"/>',
        'boxes' => '<path d="M4 13h7v7H4zM13 13h7v7h-7zM8.500 4h7v7h-7z"/>',
        'percent' => '<path d="M18 6L6 18"/><circle cx="7.500" cy="7.500" r="2.500"/><circle cx="16.500" cy="16.500" r="2.500"/>',
        'upload' => '<path d="M12 16V5M7.500 9L12 4.500 16.500 9M5 15v5h14v-5"/>',
        'lock' => '<path d="M6 11h12v9H6zM9 11V8a3 3 0 016 0v3"/>',
    ];
@endphp

<svg {{ $attributes->class('shrink-0') }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $paths[$name] ?? $paths['cube'] !!}</svg>
