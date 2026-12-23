{{-- The same facts, in the same order, for every trek, hike and package. --}}
<dl class="package-facts">
    @foreach(['Duration', 'Region', 'Route', 'Difficulty', 'Highest point', 'Distance', 'Best season', 'Accommodation', 'Meals', 'Transport', 'Permits'] as $label)
        <div><dt>{{ $label }}</dt><dd>{{ filled($facts[$label] ?? null) ? $facts[$label] : 'Not listed' }}</dd></div>
    @endforeach
</dl>
