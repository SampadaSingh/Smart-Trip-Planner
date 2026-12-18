@props(['name' => 'pin'])
@php
    $path = match ($name) {
        'search' => 'M21 21l-5-5M18 10.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z',
        'route' => 'M6 4h9a4 4 0 0 1 0 8H9a4 4 0 0 0 0 8M6 1v6M3 4h6M16 17l3 3-3 3',
        'bookmark' => 'M6 3h12v18l-6-4-6 4V3Z',
        'map' => 'm3 5 6-2 6 2 6-2v16l-6 2-6-2-6 2V5ZM9 3v16M15 5v16',
        'calendar' => 'M4 5h16v16H4V5ZM8 2v6M16 2v6M4 10h16',
        'chevron' => 'm9 5 7 7-7 7',
        'filter' => 'M4 7h16M7 12h10M10 17h4',
        'plus' => 'M12 5v14M5 12h14',
        'arrow' => 'M5 12h14m-6-6 6 6-6 6',
        'mountain' => 'm2 20 7-13 4 7 3-5 6 11H2ZM6 13l3 2 2-2',
        default => 'M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    };
@endphp
<svg {{ $attributes->merge(['class' => 'planner-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}" /></svg>
