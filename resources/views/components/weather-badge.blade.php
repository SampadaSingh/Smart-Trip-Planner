@props(['rating'])
<span {{ $attributes->class(['weather-mark']) }}>
    {{-- The picture shows the sky; the coloured word says whether it suits a visit. --}}
    <svg class="weather-icon weather-icon-{{ $rating['icon'] }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        @switch($rating['icon'])
            @case('sun')
                <circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M19.1 4.9l-1.4 1.4M6.3 17.7l-1.4 1.4"/>
                @break
            @case('rain')
                <path d="M7 15a4 4 0 0 1 .5-8 5.5 5.5 0 0 1 10.600 1.500A3.3 3.3 0 0 1 17.500 15z"/><path d="M8 18l-1 3M13 18l-1 3M18 18l-1 3"/>
                @break
            @case('storm')
                <path d="M7 15a4 4 0 0 1 .5-8 5.5 5.5 0 0 1 10.600 1.500A3.3 3.3 0 0 1 17.500 15"/><path d="M13 12l-3 5h4l-3 5"/>
                @break
            @case('snow')
                <path d="M7 15a4 4 0 0 1 .5-8 5.5 5.5 0 0 1 10.600 1.500A3.3 3.3 0 0 1 17.500 15z"/><path d="M8 19h.01M12 21h.01M16 19h.01"/>
                @break
            @case('fog')
                <path d="M4 8h16M3 12h13M6 16h15M5 20h10"/>
                @break
            @default
                <path d="M7 18a4 4 0 0 1 .5-8 5.5 5.5 0 0 1 10.600 1.500A3.3 3.3 0 0 1 17.500 18z"/>
        @endswitch
    </svg>
    <span class="weather-badge weather-badge-{{ $rating['level'] }}">{{ $rating['label'] }}</span>
</span>
