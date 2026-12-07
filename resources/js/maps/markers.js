import { textElement } from './location-search.js';
import { placeKey, displayPlace } from './place-record.js';

const categoryIcons = { attractions: '★', historic: '⌂', museums: '▣', religious: '✦', parks: '♧', viewpoints: '△', nature: '♧', restaurants: '♨', cafes: '☕', hotels: 'H', guesthouses: 'H', resorts: 'H', hospitals: '+', pharmacies: '+', bus_stations: 'B', airports: '✈', shopping: 'S', entertainment: '♪', toilets: 'WC', atms: '$' };

export function createMarkerLayer(L, map, onSelect) {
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
                const popup = textElement('div', '');
                popup.append(textElement('strong', place.name), textElement('p', `${place.category || 'Place'} · ${place.record_type === 'source_place' ? 'Imported / unreviewed' : 'Attraction catalog'}`));
                const button = textElement('button', 'Select place', 'text-link'); button.type = 'button';
                button.addEventListener('click', () => onSelect(place, true)); popup.append(button);
                marker.bindTooltip(textElement('span', place.name)); marker.bindPopup(popup);
                marker.on('click', () => onSelect(place, false));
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
        select(id, reveal = true) {
            selected = String(id);
            for (const [key, marker] of markers) marker.getElement()?.classList.toggle('is-selected', key === selected);
            const marker = markers.get(selected);
            if (marker && reveal) cluster.zoomToShowLayer(marker, () => { marker.getElement()?.classList.add('is-selected'); marker.openPopup(); });
            return Boolean(marker);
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
