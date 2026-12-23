<div class="route-map">
    <x-maps.interactive-map :config="$mapConfig" />
    <details class="more">
        <summary>All itinerary stops</summary>
        <ol class="trek-map-stop-list">
            @foreach($mapConfig['trek']['stops'] as $stop)
                <li><strong>{{ $stop['number'] }}. {{ $stop['name'] }}</strong><span>Day {{ $stop['day'] }} · {{ $stop['kind'] }}</span></li>
            @endforeach
        </ol>
    </details>
</div>
