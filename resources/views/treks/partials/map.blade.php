        <aside class="trek-map-panel" aria-label="Itinerary stops map">
            <div class="trek-map-heading"><h2>Walking trail &amp; itinerary stops</h2><p>Numbered markers are itinerary stops. Small dots follow the mapped walking trail; hover for distance along the path.</p></div>
            <x-maps.interactive-map :config="$mapConfig" />
            <ol class="trek-map-stop-list" aria-label="All itinerary stops">
                @foreach($mapConfig['trek']['stops'] as $stop)
                    <li><strong>{{ $stop['number'] }}. {{ $stop['name'] }}</strong><span>Day {{ $stop['day'] }} · {{ $stop['kind'] }}</span></li>
                @endforeach
            </ol>
        </aside>
