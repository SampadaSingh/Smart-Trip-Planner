// Draws trekking/hiking routes: mapped walking paths solid, straight-line estimates dashed.
const COLORS = { walk: '#1f7a4d', jeep: '#8a5a12', flight: '#5b4b8a' };

export function initializeTrekMap(L, manager) {
    const { map, config } = manager;
    const trek = config.trek || {};
    const layer = L.featureGroup().addTo(map);
    const escape = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    for (const route of trek.routes || []) {
        if (!route.line?.length) continue;
        const color = route.type === 'hike' ? '#c0532b' : '#1f7a4d';
        L.polyline(route.line, { color, weight: 4, opacity: 0.85 })
            .bindTooltip(escape(route.name), { sticky: true })
            .on('click', () => { window.location.href = route.url; })
            .addTo(layer);
        L.circleMarker(route.line[0], { radius: 5, color, fillOpacity: 1 }).bindTooltip(escape(route.name)).addTo(layer);
    }

    for (const stage of trek.stages || []) {
        const estimate = stage.source === 'straight_line';
        L.polyline(stage.line, {
            color: COLORS[stage.mode] || COLORS.walk, weight: estimate ? 3 : 4, opacity: estimate ? 0.7 : 0.9,
            dashArray: estimate || stage.mode === 'flight' ? '6 8' : null,
        }).bindTooltip(escape(stage.label) + (estimate ? ' (straight-line estimate)' : ''), { sticky: true }).addTo(layer);
    }

    for (const [index, stop] of (trek.stops || []).entries()) {
        const last = index === trek.stops.length - 1;
        L.circleMarker([stop.lat, stop.lng], {
            radius: index === 0 || last ? 7 : 5, color: '#173b57', weight: 2, fillColor: index === 0 ? '#1f7a4d' : (last ? '#c0532b' : '#ffffff'), fillOpacity: 1,
        }).bindTooltip(escape(stop.name) + (stop.altitude ? ` · ${Number(stop.altitude).toLocaleString()} m` : '')).addTo(layer);
    }

    const fit = () => { const bounds = layer.getBounds(); if (bounds.isValid()) map.fitBounds(bounds, { padding: [25, 25], maxZoom: 14 }); };
    manager.fit = fit;
    fit();
    manager.notify(trek.routes ? 'Click a route to open it.' : 'Solid lines follow mapped paths; dashed lines are straight-line estimates.');

    return { destroy() { layer.remove(); } };
}
