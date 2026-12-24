import { textElement } from './location-search.js';
import { placeKey, displayPlace } from './place-record.js';

const categoryIcons = { attractions: '★', historic: '⌂', museums: '▣', religious: '✦', parks: '♧', viewpoints: '△', nature: '♧', restaurants: '♨', cafes: '☕', hotels: 'H', guesthouses: 'H', resorts: 'H', hospitals: '+', pharmacies: '+', bus_stations: 'B', airports: '✈', shopping: 'S', entertainment: '♪', toilets: 'WC', atms: '$' };

// Keeps the chosen marker in the part of the map that the detail panel does not cover.
function keepClear(map, latlng, panel, center) {
    const size = map.getSize();
    const sheet = size.x < 600;
    const right = panel.offsetLeft + panel.offsetWidth;
    const offset = sheet ? [0, -panel.offsetHeight / 2] : [right / 2, 0];
    if (!center) {
        const point = map.latLngToContainerPoint(latlng);
        const covered = sheet ? point.y > size.y - panel.offsetHeight - 30 : point.x < right + 20 && point.y > panel.offsetTop - 20 && point.y < panel.offsetTop + panel.offsetHeight + 40;
        if (!covered) return;
    }
    const zoom = center ? Math.max(map.getZoom(), 15) : map.getZoom();
    map.setView(map.unproject(map.project(latlng, zoom).subtract(offset), zoom), zoom, { animate: false });
}

// With popups off, the page shows the chosen place in its own panel and the marker is only highlighted.
export function createMarkerLayer(L, map, onSelect, { popups = true } = {}) {
    const cluster = L.markerClusterGroup({ showCoverageOnHover: false, maxClusterRadius: 48, chunkedLoading: true });
    const routeLayer = L.featureGroup().addTo(map);
    map.addLayer(cluster);
    const markers = new Map();
    const routeMarkers = new Map();
    let selected = null;
    return {
        replace(places) {
            cluster.clearLayers(); markers.clear();
            for (const row of places) {
                const place = displayPlace(row);
                if (place.latitude === null || place.longitude === null || !Number.isFinite(Number(place.latitude)) || !Number.isFinite(Number(place.longitude))) continue;
                const symbol = categoryIcons[place.category_slug] || '●';
                const icon = L.divIcon({ className: 'place-marker-shell', html: `<span class="place-marker">${symbol}</span>`, iconSize: [34, 38], iconAnchor: [17, 37] });
                const marker = L.marker([Number(place.latitude), Number(place.longitude)], { icon, title: place.name, alt: place.name, keyboard: true });
                marker.bindTooltip(textElement('span', place.name));
                if (popups) {
                    const popup = textElement('div', '');
                    popup.append(textElement('strong', place.name), textElement('p', place.description ? place.description.slice(0, 120) : place.category || 'Place'));
                    const button = textElement('button', 'Select place', 'text-link'); button.type = 'button';
                    button.addEventListener('click', () => onSelect(place, true)); popup.append(button);
                    marker.bindPopup(popup);
                }
                marker.on('click', () => onSelect(place, false));
                // Clustering removes and re-adds marker elements, which would drop the highlight.
                marker.on('add', () => marker.getElement()?.classList.toggle('is-selected', placeKey(place) === selected));
                cluster.addLayer(marker); markers.set(placeKey(place), marker);
            }
            if (selected) this.select(selected, false);
        },
        setRoutePoints(points = [], color = '#167c68') {
            routeLayer.clearLayers(); routeMarkers.clear();
            points.forEach((point, index) => {
                if (point?.latitude == null || point?.longitude == null || !Number.isFinite(Number(point.latitude)) || !Number.isFinite(Number(point.longitude))) return;
                const number = index + 1;
                const name = point.name || `Stop ${number}`;
                const markerColor = /^#[0-9a-f]{6}$/i.test(color) ? color : '#167c68';
                const icon = L.divIcon({ className: 'route-marker-shell', html: `<span class="route-marker" style="background:${markerColor}">${number}</span>`, iconSize: [38, 42], iconAnchor: [19, 41] });
                const marker = L.marker([Number(point.latitude), Number(point.longitude)], { icon, title: `${number}. ${name}`, alt: `${number}. ${name}`, keyboard: true, zIndexOffset: 1000 });
                marker.bindTooltip(`${number}. ${name}`);
                routeLayer.addLayer(marker); routeMarkers.set(point.id ?? `route:${number}`, marker);
            });
        },
        select(id, reveal = true, panel = null) {
            selected = String(id);
            for (const [key, marker] of markers) marker.getElement()?.classList.toggle('is-selected', key === selected);
            const marker = markers.get(selected);
            if (!marker) return false;
            const show = () => {
                marker.getElement()?.classList.add('is-selected');
                marker.closeTooltip();
                if (popups) marker.openPopup();
                else if (panel) keepClear(map, marker.getLatLng(), panel, reveal);
            };
            if (reveal) cluster.zoomToShowLayer(marker, show);
            else if (!popups) show();
            return true;
        },
        bounds() {
            const bounds = cluster.getBounds();
            const routeBounds = routeLayer.getBounds();
            if (routeBounds.isValid()) bounds.extend(routeBounds);
            return bounds;
        },
        destroy() { cluster.clearLayers(); routeLayer.clearLayers(); map.removeLayer(cluster); map.removeLayer(routeLayer); markers.clear(); routeMarkers.clear(); },
    };
}
