import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';
import { createMarkerLayer } from './markers';
import { createRouteRenderer } from './route-renderer';
import { initializeDiscovery } from './discovery';
import { addBasemap } from './basemap';
import { initializeItineraryWorkspace } from './itinerary-workspace';
import { initializeTrekMap } from './trek-map';

window.L = L;
let pluginReady;
const instances = new Map();

export async function initializeMaps(root = document) {
    const elements = [...root.querySelectorAll('[data-map-root]')];
    if (elements.some(element => { const config = JSON.parse(element.dataset.config || '{}'); return !config.itinerary && !config.trek; })) {
        pluginReady ||= import('leaflet.markercluster');
        await pluginReady;
    }
    for (const element of elements) {
        if (instances.has(element)) continue;
        const manager = createMap(element);
        instances.set(element, manager);
        const discovery = element.closest('[data-discovery]');
        if (discovery) manager.discovery = initializeDiscovery(discovery, manager);
        if (manager.config.itinerary) manager.discovery = initializeItineraryWorkspace(L, manager);
        if (manager.config.trek) manager.discovery = initializeTrekMap(L, manager);
    }
}

export function destroyMaps() {
    for (const [element, manager] of instances) { manager.destroy(); instances.delete(element); }
}

function createMap(element) {
    const config = JSON.parse(element.dataset.config || '{}');
    const signalOwner = new AbortController();
    const notice = element.querySelector('[data-map-notice]');
    const tiles = config.tiles || {};
    const map = L.map(element.querySelector('[data-map-canvas]'), { scrollWheelZoom: false, zoomAnimation: false, minZoom: 0, maxZoom: tiles.max_zoom || 19 }).setView([27.7172, 85.324], 12);
    addBasemap(L, map, tiles, notice, signalOwner.signal);
    let locating = false;
    let locationMarker;
    let alive = true;
    const markerLayer = config.itinerary || config.trek ? { replace() {}, destroy() {}, bounds: () => L.latLngBounds([]) } : createMarkerLayer(L, map, (place, focus) => {
        element.dispatchEvent(new CustomEvent('map:select', { detail: { place, focus }, bubbles: true }));
    }, { popups: !element.closest('[data-discovery]') });
    const route = createRouteRenderer(L, map);
    const canvas = element.querySelector('[data-map-canvas]');
    let drawn = canvas.clientWidth > 0;
    const resizeObserver = new ResizeObserver(() => { if (alive && !manager.reveal()) map.invalidateSize({ pan: false }); });
    const manager = {
        element, config, map, markers: markerLayer, route,
        notify(message) { notice.textContent = message; },
        fit() { const bounds = markerLayer.bounds(); if (bounds.isValid()) map.fitBounds(bounds, { padding: [25, 25], maxZoom: 15 }); },
        // A map drawn in a hidden panel has no size, so its view only makes sense once it is shown.
        reveal() {
            if (drawn || !canvas.clientWidth) return false;
            drawn = true;
            map.invalidateSize();
            this.fit();
            return true;
        },
        setPlaces(places, fit = false) { markerLayer.replace(places); if (fit) this.fit(); },
        destroy() { alive = false; resizeObserver.disconnect(); this.discovery?.destroy(); signalOwner.abort(); route.clear(); markerLayer.destroy(); map.remove(); },
    };
    manager.setPlaces(config.places || [], true);
    resizeObserver.observe(canvas);
    document.addEventListener('planner:resize', () => manager.reveal(), { signal: signalOwner.signal });
    element.querySelector('[data-map-fit]').addEventListener('click', () => manager.fit(), { signal: signalOwner.signal });
    element.querySelector('[data-map-locate]').addEventListener('click', () => {
        if (locating) return;
        if (!navigator.geolocation) { manager.notify('Location is unavailable in this browser. Select a place or move the map instead.'); return; }
        locating = true; manager.notify('Waiting for location permission…');
        navigator.geolocation.getCurrentPosition((position) => {
            locating = false; if (!alive) return;
            const point = [position.coords.latitude, position.coords.longitude];
            if (locationMarker) map.removeLayer(locationMarker);
            locationMarker = L.circleMarker(point, { radius: 8, color: '#3187c8', fillOpacity: 0.6 }).addTo(map).bindTooltip('Your requested location');
            map.setView(point, 14); manager.notify('Location shown for this request. No continuous tracking is used.');
        }, () => { locating = false; if (alive) manager.notify('Location permission was denied or a position could not be found. Move the map or select a place instead.'); }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 });
    }, { signal: signalOwner.signal });
    const expand = element.querySelector('[data-map-fullscreen]');
    const updateExpand = () => {
        const expanded = document.fullscreenElement === element || element.classList.contains('map-expanded');
        expand.setAttribute('aria-pressed', String(expanded)); expand.textContent = expanded ? 'Close expanded map' : 'Expand map';
        setTimeout(() => { if (alive) map.invalidateSize(); }, 100);
    };
    expand.addEventListener('click', async () => {
        try {
            if (document.fullscreenElement === element) await document.exitFullscreen();
            else if (element.classList.contains('map-expanded')) element.classList.remove('map-expanded');
            else if (element.requestFullscreen) await element.requestFullscreen();
            else element.classList.add('map-expanded');
        } catch { element.classList.toggle('map-expanded'); }
        updateExpand();
    }, { signal: signalOwner.signal });
    document.addEventListener('fullscreenchange', updateExpand, { signal: signalOwner.signal });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && element.classList.contains('map-expanded')) { element.classList.remove('map-expanded'); updateExpand(); expand.focus(); } }, { signal: signalOwner.signal });
    return manager;
}

window.addEventListener('pagehide', destroyMaps);
window.addEventListener('pageshow', (event) => { if (event.persisted) initializeMaps(); });
