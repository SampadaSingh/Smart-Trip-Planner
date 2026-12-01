@props(['config' => []])
<section {{ $attributes->merge(['class' => 'geographic-map-panel']) }} data-map-root data-config="{{ json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}" aria-label="Interactive places map">
    <div class="map-toolbar">
        <button type="button" class="quiet-button" data-map-fit>Fit places</button>
        <button type="button" class="quiet-button" data-map-locate>Use my location</button>
        <button type="button" class="quiet-button" data-map-fullscreen aria-pressed="false">Expand map</button>
    </div>
    <div data-map-canvas class="geographic-map" tabindex="0" aria-label="Map. Use the place list for an accessible alternative."></div>
    <p class="map-notice" data-map-notice role="status">Loading map. Places are also available in the list.</p>
    <p class="map-attribution">Map data © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap contributors</a>. <span>Place coordinates may represent an OSM point or approximate center.</span></p>
</section>
