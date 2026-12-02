import { LatestRequest, queryUrl, textElement } from './location-search.js';
import { placeKey, displayPlace, routePoint } from './place-record.js';

export function markerPlacesWithSelection(rows, selected, limit = 250) {
    const bounded = rows.slice(0, Math.max(1, limit));
    if (!selected || bounded.some((place) => placeKey(place) === placeKey(selected)) || selected.latitude === null || selected.longitude === null) return bounded;
    if (!Number.isFinite(Number(selected.latitude)) || !Number.isFinite(Number(selected.longitude))) return bounded;
    return [...bounded.slice(0, Math.max(0, limit - 1)), selected];
}

export function initializeDiscovery(root, manager) {
    const listeners = new AbortController();
    const on = (element, type, callback) => element?.addEventListener(type, callback, { signal: listeners.signal });
    const streams = Object.fromEntries(['places', 'suggestions', 'locations', 'route'].map((key) => [key, new LatestRequest()]));
    const search = root.querySelector('[data-place-search]');
    const list = root.querySelector('[data-place-list]');
    const pagination = root.querySelector('[data-place-pagination]');
    const status = root.querySelector('[data-search-status]');
    const details = root.querySelector('[data-selected-detail]');
    const suggestions = root.querySelector('[data-suggestions]');
    const routeStops = root.querySelector('[data-route-stops]');
    const routeStatus = root.querySelector('[data-route-status]');
    let places = new Map((manager.config.places || []).map((row) => { const place = displayPlace(row); return [placeKey(place), place]; }));
    let selected = null;
    let routePoints = [];
    let boundsTimer;
    let suggestionTimer;
    let destroyed = false;
    let suppressBoundsUntil = 0;
    let currentMode = 'search';
    let currentBounds;
    let nearbyCenter;
    let nearbyRadius;
    const fitPlaces = () => { suppressBoundsUntil = Date.now() + 1000; clearTimeout(boundsTimer); manager.fit(); };
    const filters = () => Object.fromEntries(new FormData(search));
    const error = (target, exception) => { target.textContent = exception.message || 'Unable to load this information. Try again.'; };

    function select(place, reveal = true, focus = false) {
        place = displayPlace(place);
        selected = place;
        manager.markers.select(placeKey(place), reveal);
        for (const card of list.querySelectorAll('[data-place-card]')) card.classList.toggle('is-selected', card.dataset.placeCard === placeKey(place));
        details.replaceChildren(textElement('p', place.category || 'Place', 'eyebrow'), textElement('h2', place.name));
        details.classList?.add?.('has-selection');
        if (root.hasAttribute?.('data-planner-workspace') && focus) root.dispatchEvent(new CustomEvent('planner:show-map'));
        details.append(textElement('p', [place.destination, place.address].filter(Boolean).join(' · ')));
        details.append(textElement('p', place.record_type === 'source_place' ? 'Imported source · Unreviewed. Saving requires promotion to an attraction.' : 'Attraction catalog · See review status below.', 'field-hint'));
        if (place.distance_meters !== null && place.distance_meters !== undefined) details.append(textElement('p', `${(place.distance_meters / 1000).toFixed(2)} km straight-line distance`, 'field-hint'));
        const coordinateLabel = { osm_point: 'OSM point; not a verified entrance', osm_node: 'OSM point; not a verified entrance', osm_center: 'representative map center', osm_bbox_midpoint: 'approximate source bounding-box midpoint', administrator: 'administrator supplied coordinates' }[place.coordinate_source] || 'unverified coordinates';
        details.append(textElement('p', `Location: ${coordinateLabel}. Review: ${(place.verification_status || 'unverified').replaceAll('_', ' ')}.`, 'field-hint'));
        if (place.url) { const link = textElement('a', place.record_type === 'source_place' ? 'View imported source details' : 'View attraction details', 'text-link'); link.href = place.url; details.append(link); }
        if (manager.config.routeUrl && place.latitude !== null && place.longitude !== null) {
            const add = textElement('button', 'Add route stop', 'button button-outline button-small'); add.type = 'button';
            on(add, 'click', () => addRoutePoint(place)); details.append(add);
        }
        if (focus) details.focus();
        for (const card of list.querySelectorAll('[data-place-card]')) if (card.dataset.placeCard === placeKey(place)) card.scrollIntoView({ block: 'nearest', behavior: 'auto' });
    }

    function renderPlaces(data, message, meta = null) {
        const rows = (data || []).map(displayPlace);
        places = new Map(rows.map((place) => [placeKey(place), place]));
        list.replaceChildren();
        for (const place of rows) {
            const article = textElement('article', '', 'place-list-item'); article.dataset.placeCard = placeKey(place);
            const copy = textElement('div', '', 'planner-place-copy');
            const symbol = textElement('span', '⌖', 'planner-place-symbol'); symbol.setAttribute('aria-hidden', 'true');
            copy.append(textElement('span', place.category || 'Place', 'eyebrow'));
            copy.append(textElement('small', place.record_type === 'source_place' ? 'Imported · Unreviewed' : 'Attraction catalog'));
            const heading = textElement('h2', ''); const link = textElement('a', place.name); link.href = place.url; heading.append(link); copy.append(heading);
            copy.append(textElement('p', place.destination || ''));
            if (place.distance_meters !== null && place.distance_meters !== undefined) copy.append(textElement('p', `${(place.distance_meters / 1000).toFixed(2)} km straight-line distance`, 'field-hint'));
            const button = textElement('button', 'Show on map ↗', 'text-link'); button.type = 'button'; button.dataset.selectPlace = placeKey(place); copy.append(button); article.append(symbol, copy); list.append(article);
        }
        if (!rows.length) list.append(textElement('p', 'No matching places. Try a smaller area, another destination or category.', 'empty-state'));
        manager.setPlaces(markerPlacesWithSelection(rows, selected, manager.config.markerLimit || 250));
        pagination.replaceChildren();
        if (meta && (meta.last_page > 1 || meta.current_page > 1 || meta.has_more)) {
            for (const [label, page] of [['Previous', meta.current_page - 1], ['Next', meta.current_page + 1]]) {
                if (page < 1 || (meta.last_page !== undefined ? page > meta.last_page : label === 'Next' && !meta.has_more)) continue;
                const button = textElement('button', label, 'button button-outline button-small'); button.type = 'button'; on(button, 'click', () => currentMode === 'nearby' ? searchNearby(page) : currentMode === 'bounds' ? searchBounds(page) : searchPlaces(page)); pagination.append(button);
            }
            pagination.append(textElement('span', `Page ${meta.current_page}${meta.last_page ? ` of ${meta.last_page}` : ''}`, 'field-hint'));
        }
        status.textContent = message;
        const resultCount = root.querySelector('[data-result-count]');
        if (resultCount) resultCount.textContent = meta?.total ?? rows.length;
        if (selected) select(places.get(placeKey(selected)) || selected, false);
    }

    async function searchPlaces(page = 1) {
        currentMode = 'search';
        clearTimeout(boundsTimer);
        selected = null;
        manager.markers.select(null, false);
        details.replaceChildren(textElement('h2', 'Select a place'), textElement('p', 'Choose a place from the list or map to inspect its details.'));
        details.classList?.remove?.('has-selection');
        status.textContent = 'Searching local places…';
        try {
            const result = await streams.places.get(queryUrl(manager.config.searchUrl, { ...filters(), page }));
            if (!result) return;
            renderPlaces(result.data, result.meta.total === undefined ? `${result.data.length} imported places on this page${result.meta.has_more ? '; more available' : ''}.` : `${result.meta.total} catalog places.`, result.meta);
            fitPlaces(); suggestions.hidden = true;
            const stateUrl = queryUrl(search.action, { ...filters(), page }); history.replaceState({}, '', stateUrl);
            if (!result.data.length && result.destinations?.length) {
                status.textContent = `Found ${result.destinations.length} destination matches. Select one from the suggestions or destination filter.`;
                renderSuggestions(result);
            }
        } catch (exception) { error(status, exception); }
    }

    async function searchBounds(page = 1) {
        clearTimeout(boundsTimer);
        currentMode = 'bounds';
        const bounds = manager.map.getBounds();
        const west = ((bounds.getWest() + 180) % 360 + 360) % 360 - 180;
        const east = ((bounds.getEast() + 180) % 360 + 360) % 360 - 180;
        status.textContent = 'Searching visible local map area…';
        try {
            if (page === 1) currentBounds = { south: Math.max(-90, bounds.getSouth()), north: Math.min(90, bounds.getNorth()), west, east };
            const result = await streams.places.get(queryUrl(manager.config.boundsUrl, { ...filters(), ...currentBounds, page }));
            if (result) renderPlaces(result.data, result.truncated ? 'This area has more places. Zoom in or filter to see a complete selection.' : `${result.data.length} places in this map area.`, result.meta);
        } catch (exception) { error(status, exception); }
    }

    function renderSuggestions(result) {
        suggestions.replaceChildren();
        for (const destination of result.destinations || []) {
            const item = textElement('li', ''); const button = textElement('button', `${destination.name} · Destination`, 'quiet-button'); button.type = 'button';
            on(button, 'click', () => { search.elements.destination_id.value = destination.id; search.elements.q.value = ''; searchPlaces(); }); item.append(button); suggestions.append(item);
        }
        for (const place of (result.data || []).slice(0, 5).map(displayPlace)) {
            const item = textElement('li', ''); const link = textElement('a', place.name, 'quiet-button'); link.href = place.url; item.append(link); suggestions.append(item);
        }
        suggestions.hidden = !suggestions.children.length;
    }

    function addRoutePoint(place) {
        if (routePoints.length >= 10) { routeStatus.textContent = 'A route preview supports up to 10 stops. Remove a stop first.'; return; }
        if (!Number.isFinite(Number(place.latitude)) || !Number.isFinite(Number(place.longitude))) return;
        routePoints.push(routePoint(place));
        manager.route.clear(); streams.route.destroy(); renderRouteStops();
        routeStatus.textContent = 'Stops changed. Calculate the road route to update the preview.';
        if (root.hasAttribute?.('data-planner-workspace')) root.dispatchEvent(new CustomEvent('planner:show-route'));
    }

    function renderRouteStops() {
        routeStops?.replaceChildren();
        root.querySelectorAll('[data-route-count]').forEach((count) => { count.textContent = routePoints.length; });
        const empty = root.querySelector('[data-route-empty]');
        if (empty) empty.hidden = routePoints.length > 0;
        routePoints.forEach((point, index) => {
            const label = `${point.name}${point.record_type === 'source_place' ? ' · Imported/unreviewed' : ''} (${index === 0 ? 'Origin' : index === routePoints.length - 1 ? 'Destination' : 'Stop'}) `;
            const item = textElement('li', root.hasAttribute?.('data-planner-workspace') ? label : `${index + 1}. ${label}`);
            const remove = textElement('button', 'Remove', 'text-link'); remove.type = 'button'; remove.setAttribute('aria-label', `Remove ${point.name}`);
            on(remove, 'click', () => { routePoints.splice(index, 1); manager.route.clear(); streams.route.destroy(); renderRouteStops(); routeStatus.textContent = 'Stops changed. Calculate the updated road route.'; }); item.append(remove); routeStops.append(item);
        });
    }

    on(search, 'submit', (event) => { event.preventDefault(); searchPlaces(); });
    on(search.elements.q, 'input', () => {
        clearTimeout(suggestionTimer); streams.suggestions.destroy();
        if (search.elements.q.value.trim().length < 2) { suggestions.hidden = true; return; }
        suggestionTimer = setTimeout(async () => { try { const result = await streams.suggestions.get(queryUrl(manager.config.searchUrl, { ...filters(), q: search.elements.q.value.trim(), page: 1 })); if (result) renderSuggestions(result); } catch { suggestions.hidden = true; } }, 300);
    });
    on(search.elements.q, 'keydown', (event) => { if (event.key === 'Escape') suggestions.hidden = true; });
    on(root, 'click', (event) => {
        const button = event.target.closest('[data-select-place]');
        if (button && places.has(button.dataset.selectPlace)) select(places.get(button.dataset.selectPlace), true, true);
    });
    on(root, 'map:select', (event) => select(event.detail.place, false, event.detail.focus));
    on(root.querySelector('[data-search-bounds]'), 'click', () => searchBounds());
    on(root.querySelector('[data-catalog-switch]'), 'change', () => search.submit());
    async function searchNearby(page = 1) {
        currentMode = 'nearby';
        clearTimeout(boundsTimer);
        const center = selected?.latitude !== null && selected?.latitude !== undefined ? selected : { latitude: manager.map.getCenter().lat, longitude: manager.map.getCenter().lng };
        if (page === 1) { nearbyCenter = center; nearbyRadius = root.querySelector('[data-nearby-radius]').value; }
        status.textContent = 'Finding nearby local places…';
        try {
            const result = await streams.places.get(queryUrl(manager.config.nearbyUrl, { ...filters(), latitude: nearbyCenter.latitude, longitude: nearbyCenter.longitude, radius: nearbyRadius, page }));
            if (result) { renderPlaces(result.data, result.truncated ? 'Dense area: narrow the radius or filters. Distances are straight-line proximity.' : `${result.data.length} nearby places, ordered by straight-line distance.`, result.meta); fitPlaces(); }
        } catch (exception) { error(status, exception); }
    }
    on(root.querySelector('[data-search-nearby]'), 'click', () => searchNearby());
    const onMove = () => { clearTimeout(boundsTimer); if (Date.now() < suppressBoundsUntil) return; boundsTimer = setTimeout(() => { if (!destroyed) searchBounds(); }, 500); };
    manager.map.on('moveend', onMove);
    const locationStatus = root.querySelector('[data-location-status]');
    const locationResults = root.querySelector('[data-location-results]');
    function showLocations(rows) {
        locationResults.replaceChildren();
        for (const place of rows) {
            const item = textElement('li', ''); const button = textElement('button', place.name, 'text-link'); button.type = 'button';
            on(button, 'click', () => { manager.map.setView([place.latitude, place.longitude], 14); addRoutePoint(place); }); item.append(button); locationResults.append(item);
        }
        locationStatus.textContent = rows.length ? 'Select a result to center the map and add it as a route stop.' : 'No locations found.';
    }
    on(root.querySelector('[data-location-search]'), 'submit', async (event) => {
        event.preventDefault(); locationStatus.textContent = 'Finding location…';
        try { const result = await streams.locations.get(queryUrl(manager.config.geocodeUrl, { q: new FormData(event.currentTarget).get('q') })); if (result) showLocations(result.data); } catch (exception) { error(locationStatus, exception); }
    });
    on(root.querySelector('[data-reverse-location]'), 'click', async () => {
        locationStatus.textContent = 'Identifying map center…';
        const center = manager.map.getCenter();
        try { const result = await streams.locations.get(queryUrl(manager.config.reverseUrl, { latitude: center.lat, longitude: center.lng })); if (result) showLocations([result.data]); } catch (exception) { error(locationStatus, exception); }
    });
    on(root.querySelector('[data-route-clear]'), 'click', () => { routePoints = []; streams.route.destroy(); manager.route.clear(); renderRouteStops(); routeStatus.textContent = 'Select an origin and destination to begin.'; });
    on(root.querySelector('[data-route-form]'), 'submit', async (event) => {
        event.preventDefault();
        if (routePoints.length < 2) { routeStatus.textContent = 'Add at least an origin and destination.'; return; }
        routeStatus.textContent = 'Calculating supported road route…';
        manager.route.clear();
        try {
            const result = await streams.route.get(manager.config.routeUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ points: routePoints.map(({ latitude, longitude, id }) => ({ latitude, longitude, ...(id === undefined ? {} : { id }) })), profile: new FormData(event.currentTarget).get('profile') }) });
            if (!result) return;
            manager.route.show(result.data.geometry);
            routeStatus.textContent = `${(result.data.distance_meters / 1000).toFixed(2)} km road distance · approximately ${Math.round(result.data.duration_seconds / 60)} minutes. Source: ${result.data.provider}, ${result.data.profile}. Retrieved ${result.data.retrieved_at}. No live traffic estimate.`;
        } catch (exception) { error(routeStatus, exception); }
    });

    return { destroy() { destroyed = true; listeners.abort(); clearTimeout(boundsTimer); clearTimeout(suggestionTimer); manager.map.off('moveend', onMove); Object.values(streams).forEach((stream) => stream.destroy()); } };
}
