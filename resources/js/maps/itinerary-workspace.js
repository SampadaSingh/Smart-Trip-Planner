import { routeCoordinates } from './route-renderer.js';
import { createItineraryRoadLoader } from './itinerary-roads.js';
import { initializeItineraryEditor } from './itinerary-editor.js';

export function visibleRoadGeometry(route) {
    if (route.status !== 'available' || !['osrm', 'osrm_foot'].includes(route.provider) || !Number.isFinite(Number(route.distance)) || route.distance === null || Number(route.distance) < 0 || Number(route.distance) > 1000) return null;
    try { return routeCoordinates(route.geometry); } catch { return null; }
}

export function initializeItineraryWorkspace(L, manager) {
    const root = manager.element.closest('[data-itinerary-workspace]');
    initializeItineraryEditor(root);
    const { map, config } = manager;
    const owner = new AbortController();
    const loadRoad = createItineraryRoadLoader(config.routeUrl, owner.signal);
    const layer = L.featureGroup().addTo(map);
    const markers = new Map();
    let context = config.itinerary.initialDay || config.itinerary.days[0]?.id;
    let observer;
    let render = 0;
    let selected = null;
    const isCompact = () => window.matchMedia('(max-width: 899px)').matches;
    function showMobilePanel(panel) {
        root.dataset.mobilePanel = panel;
        root.querySelectorAll('[data-itinerary-panel]').forEach(control =>
            control.setAttribute('aria-pressed', String(control.dataset.itineraryPanel === panel)));
    }
    // Highlights one stop in both the list and the map. `reveal` scrolls and focuses the list entry.
    const stopPoint = stop => {
        if (stop?.latitude == null || stop.longitude == null) return null;
        const point = [Number(stop.latitude), Number(stop.longitude)];
        return point.every(Number.isFinite) && Math.abs(point[0]) <= 90 && Math.abs(point[1]) <= 180 ? point : null;
    };
    const select = (id, reveal = false) => {
        selected = id;
        let target;
        root.querySelectorAll('[data-itinerary-card]').forEach(card => {
            const active = card.dataset.itineraryCard === id;
            card.classList.toggle('is-selected', active);
            card.querySelector('button')?.setAttribute('aria-pressed', String(active));
            if (active) target = card;
        });
        markers.forEach((marker, key) => marker.getElement()?.classList.toggle('is-selected', key === id));
        const marker = markers.get(id);
        if (marker) { marker.openPopup(); map.panTo(marker.getLatLng()); }
        else manager.notify('This stop has no recorded map coordinates. Its schedule remains available in the list.');
        if (reveal && target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            target.querySelector('button')?.focus({ preventScroll: true });
        }
    };
    const revealInPlan = id => {
        if (isCompact()) showMobilePanel('day');
        requestAnimationFrame(() => select(id, true));
    };
    const popupFor = (stop, kind) => {
        const popup = document.createElement('div');
        const label = document.createElement('strong');
        label.textContent = `${stop.number}. ${stop.name}${stop.visited ? ' · Visited' : ''}`;
        const note = document.createElement('p');
        note.textContent = kind === 'choice' ? 'Saved choice · not yet scheduled' : kind === 'explore' ? 'Catalog attraction · not in this itinerary' : 'Scheduled stop in this itinerary';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'text-link itinerary-popup-link';
        button.textContent = 'Show in plan';
        button.addEventListener('click', () => revealInPlan(stop.id));
        popup.append(label, note, button);
        return popup;
    };
    const fit = () => {
        const bounds = layer.getBounds();
        if (bounds.isValid()) {
            map.fitBounds(bounds, { padding: [35, 35], maxZoom: 14 });
            return;
        }
        const fallback = config.itinerary.fallbackPoints?.filter(point => point.every(value => value != null && value !== '' && Number.isFinite(Number(value))));
        if (fallback?.length) map.fitBounds(fallback, { padding: [35, 35], maxZoom: 12 });
    };
    const show = id => {
        if (context === id && render > 0) { fit(); return; }
        const currentRender = ++render;
        context = id;
        observer?.disconnect();
        layer.clearLayers(); markers.clear();
        root.querySelectorAll('[data-itinerary-day]').forEach(panel => { panel.hidden = panel.dataset.itineraryDay !== id; });
        root.querySelectorAll('[data-itinerary-context]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.itineraryContext === id)));
        const exploring = id === 'explore';
        const day = config.itinerary.days.find(day => day.id === id);
        const color = exploring ? '#b66b22' : day?.color;
        const kind = exploring ? 'explore' : day?.kind === 'choices' ? 'choice' : 'stop';
        for (const stop of exploring ? config.itinerary.explore : day?.stops || []) {
            // Breaks and waiting have no number and no pin.
            if (stop.number == null || stop.latitude == null || stop.longitude == null) continue;
            const point = [Number(stop.latitude), Number(stop.longitude)];
            if (!point.every(Number.isFinite) || Math.abs(point[0]) > 90 || Math.abs(point[1]) > 180) continue;
            const title = `${stop.number}. ${stop.name}${stop.visited ? ' · Visited' : ''}`;
            const style = kind === 'choice' ? `border-color:${color};color:${color}` : `background:${color}`;
            const icon = L.divIcon({ className: `itinerary-pin is-${kind} ${stop.visited ? 'is-visited' : ''}`, html: `<span style="${style}">${stop.number}</span>`, iconSize: [34, 34], iconAnchor: [17, 17] });
            const marker = L.marker(point, { icon, title, alt: title, keyboard: true }).bindPopup(popupFor(stop, kind), { minWidth: 180, autoPanPadding: [24, 24] }).addTo(layer);
            marker.on('click', () => select(stop.id, !isCompact())); markers.set(stop.id, marker);
        }
        let withheld = 0;
        let estimated = 0;
        // A leg without road geometry is joined by a dotted straight line, so the order stays readable. It is not a road.
        const straight = new Map();
        let last = null;
        for (const route of day?.routes || []) {
            const from = stopPoint(route.points?.[0]) || last;
            const to = stopPoint(route.points?.[1]);
            const coordinates = visibleRoadGeometry(route);
            let drawn = Boolean(coordinates);
            if (coordinates) L.polyline(coordinates, { color, weight: 5, className: 'itinerary-saved-line' }).addTo(layer);
            else if (route.status === 'estimated') {
                estimated++;
                // Trek legs without a mapped path keep a straight line between stops, drawn dashed as an estimate.
                if (route.provider === 'straight_line' && route.geometry) {
                    try { L.polyline(routeCoordinates(route.geometry), { color, weight: 3, opacity: 0.7, dashArray: '6 8', className: 'itinerary-estimate-line' }).addTo(layer); drawn = true; } catch { /* invalid saved line */ }
                }
            }
            else withheld++;
            if (!drawn && from && to && (from[0] !== to[0] || from[1] !== to[1])) {
                const line = L.polyline([from, to], { color, weight: 3, opacity: 0.85, dashArray: '1 8', lineCap: 'round', className: 'itinerary-straight-line' });
                line.addTo(layer);
                line.bindTooltip?.('Approximate straight line, not a road route', { sticky: true });
                straight.set(route, line);
            }
            // A stop without coordinates is bridged from the last one that has them.
            last = to || from;
        }
        // Resolve only consecutive saved legs, sequentially, sharing cached results across day switches.
        if (config.routeUrl && !exploring) (async () => {
            let available = (day?.routes || []).filter(route => visibleRoadGeometry(route)).length;
            let unavailable = 0;
            for (const route of day?.routes || []) {
                if (owner.signal.aborted || currentRender !== render) return;
                if (visibleRoadGeometry(route)) continue;
                const status = root.querySelector(`[data-road-status="${route.id}"]`);
                if (route.status === 'estimated') {
                    if (status) status.textContent = route.notes || 'Distance and time estimate only. No verified path geometry.';
                    continue;
                }
                if (status) status.textContent = 'Loading current OSRM road preview…';
                try {
                    const result = await loadRoad(route);
                    if (owner.signal.aborted || currentRender !== render) return;
                    L.polyline(routeCoordinates(result.geometry), { color, weight: 4, opacity: 0.85, dashArray: '8 9', className: 'itinerary-preview-line' }).addTo(layer);
                    if (straight.has(route)) { layer.removeLayer?.(straight.get(route)); straight.delete(route); }
                    available++;
                    if (status) status.textContent = `Current road preview: ${(result.distance_meters / 1000).toFixed(1)} km · ${Math.round(result.duration_seconds / 60)} min. Saved schedule and estimates are unchanged.`;
                } catch (error) {
                    unavailable++;
                    if (currentRender === render && status && !owner.signal.aborted) status.textContent = `No route line: ${error.message}`;
                }
            }
            if (currentRender === render && !owner.signal.aborted) manager.notify(`${available} road line(s) shown (dashed lines are current previews, not saved routes). ${estimated ? `${estimated} travel leg(s) are estimates.` : ''} ${straight.size ? `${straight.size} dotted line(s) are approximate, not roads.` : ''} ${unavailable ? `${unavailable} leg(s) unavailable.` : 'Select a stop to inspect it.'}`);
        })();
        manager.notify(straight.size ? `${straight.size} dotted line(s) are approximate straight connections, not roads.` : 'Select a numbered marker or a card to explore.');
        fit();
        if (exploring && typeof IntersectionObserver !== 'undefined') {
            observer = new IntersectionObserver(entries => {
                const entry = entries.filter(entry => entry.isIntersecting).sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
                if (entry && context === 'explore') select(entry.target.dataset.itineraryCard);
            }, { root: window.matchMedia('(min-width: 900px)').matches ? root.querySelector('.itinerary-sidebar') : null, threshold: 0.65 });
            root.querySelectorAll('[data-itinerary-day="explore"] [data-itinerary-card]').forEach(card => observer.observe(card));
        }
    };
    root.addEventListener('click', event => {
        const sectionLink = event.target.closest?.('.trip-plan-rail a');
        const button = event.target.closest?.('button');
        if (!button) {
            if (sectionLink && isCompact()) showMobilePanel('day');
            return;
        }
        if (button.dataset.itineraryContext) {
            show(button.dataset.itineraryContext);
            if (isCompact()) showMobilePanel('day');
        }
        if (button.dataset.itinerarySelect) {
            const id = button.dataset.itinerarySelect;
            if (isCompact()) {
                showMobilePanel('map');
                requestAnimationFrame(() => { map.invalidateSize(); select(id); });
                root.querySelector('[data-itinerary-panel="map"]')?.focus({ preventScroll: true });
            } else select(id);
        }
        if (button.dataset.itineraryPanel) {
            showMobilePanel(button.dataset.itineraryPanel);
            requestAnimationFrame(() => {
                map.invalidateSize(); fit();
                // A popup opened while the map was hidden is re-placed once the map has a real size.
                if (button.dataset.itineraryPanel === 'map') markers.get(selected)?.openPopup();
            });
        }
    }, { signal: owner.signal });
    manager.fit = fit;
    show(context);
    return { destroy() { ++render; owner.abort(); observer?.disconnect(); layer.remove(); } };
}
