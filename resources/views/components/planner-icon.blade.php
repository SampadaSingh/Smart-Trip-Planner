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
        'clock' => 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'altitude' => 'm3 17 6-6 4 4 8-8M15 7h6v6',
        'bed' => 'M3 6v13M3 9h14a4 4 0 0 1 4 4v6M3 16h18M7 12h3',
        'utensils' => 'M6 3v7a2 2 0 0 0 4 0V3M8 3v18M17 21V3c-3 2-3 9 0 10',
        'bus' => 'M5 4h14v13H5V4ZM5 11h14M8 17v3M16 17v3M8 14h.01M16 14h.01',
        'wallet' => 'M3 6h16v4M3 6v13h18v-9H5a2 2 0 0 1-2-4M16 14h.01',
        'compass' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM15 9l-2 4-4 2 2-4 4-2Z',
        'users' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM2 21a7 7 0 0 1 14 0M16 3a4 4 0 0 1 0 8M18 15a7 7 0 0 1 4 6',
        'check' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM8 12l3 3 5-6',
        'minus' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM8 12h8',
        'shield' => 'M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6l-8-3ZM9 12l2 2 4-4',
        'images' => 'M7 3h14v13H7V3ZM3 8v13h13M7 13l4-4 6 6M17 7h.01',
        'tag' => 'M3 12V3h9l9 9-9 9-9-9ZM8 8h.01',
        'sun' => 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M19 5l-1.5 1.5M6.5 17.5 5 19',
        'close' => 'M6 6l12 12M18 6 6 18',
        'back' => 'm15 5-7 7 7 7',
        'mountain' => 'm2 20 7-13 4 7 3-5 6 11H2ZM6 13l3 2 2-2',
        default => 'M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    };
@endphp
<svg {{ $attributes->merge(['class' => 'planner-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}" /></svg>
