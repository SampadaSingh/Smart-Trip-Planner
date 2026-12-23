// Draws trekking/hiking routes: mapped walking paths solid, straight-line estimates dashed.
const DAY_COLORS = ['#167c68', '#a36b16', '#327ba2', '#a54e59', '#647d29', '#47726d'];
const dayColor = day => DAY_COLORS[(Math.max(1, Number(day)) - 1) % DAY_COLORS.length];

export function groupTrekStops(stops) {
    const groups = new Map();
    for (const stop of stops) {
        if (stop.lat == null || stop.lng == null || !Number.isFinite(Number(stop.lat)) || !Number.isFinite(Number(stop.lng))) continue;
        const key = `${Number(stop.lat).toFixed(7)},${Number(stop.lng).toFixed(7)}`;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(stop);
    }
    return [...groups.values()];
}

export function initializeTrekMap(L, manager) {
    const { map, config } = manager;
    const trek = config.trek || {};
    const layer = L.featureGroup().addTo(map);
    const owner = new AbortController();
    const stageLines = new Map();
    const stopMarkers = new Map();
    const escape = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    for (const route of trek.routes || []) {
        if (!route.line?.length) continue;
        const color = route.type === 'hike' ? '#c0532b' : '#1f7a4d';
        L.polyline(route.line, { color, weight: 4, opacity: 0.85, dashArray: route.estimated ? '6 8' : null })
            .bindTooltip(escape(route.name) + (route.estimated ? ' (stage overview, includes unmapped paths)' : ''), { sticky: true })
            .on('click', () => { window.location.href = route.url; })
            .addTo(layer);
        L.circleMarker(route.line[0], { radius: 5, color, fillOpacity: 1 }).bindTooltip(escape(route.name)).addTo(layer);
    }

    for (const stage of trek.stages || []) {
        if (stage.mode === 'rest' || stage.line?.length < 2) continue;
        const estimate = stage.source === 'straight_line';
        const line = L.polyline(stage.line, {
            color: dayColor(stage.day), weight: estimate ? 3 : 4, opacity: estimate ? 0.7 : 0.9,
            dashArray: estimate || stage.mode === 'flight' ? '6 8' : null,
        }).bindTooltip(escape(stage.label) + (estimate ? ' (straight-line estimate)' : ''), { sticky: true }).addTo(layer);
        stageLines.set(String(stage.id), line);
    }

    for (const point of trek.trail_points || []) {
        L.circleMarker([point.lat, point.lng], { radius: 4, color: 'white', weight: 1,
            fillColor: dayColor(point.day), fillOpacity: 0.95 })
            .bindTooltip(escape(point.label)).addTo(layer);
    }

    for (const visits of groupTrekStops(trek.stops || [])) {
        const stop = visits[0];
        const numbers = visits.map(visit => Number(visit.number)).join(', ');
        const icon = L.divIcon({ className: 'trek-stop-icon',
            html: `<span style="background:${dayColor(stop.day)}">${numbers}</span>`, iconSize: [48, 36], iconAnchor: [24, 18] });
        const marker = L.marker([Number(stop.lat), Number(stop.lng)], { icon, title: `${numbers}. ${stop.name}`, keyboard: true, zIndexOffset: 1000 });
        const detail = visits.map(visit => `<div><strong>${Number(visit.number)}. ${escape(visit.name)}</strong><br>Day ${Number(visit.day)} · ${escape(visit.kind)}${visit.altitude ? ` · ${Number(visit.altitude).toLocaleString()} m` : ''}</div>`).join('<hr>');
        marker.bindTooltip(`${escape(stop.name)} · ${visits.map(visit => `Day ${Number(visit.day)}`).filter((value, index, all) => all.indexOf(value) === index).join(', ')}`, { permanent: true, direction: 'top', offset: [0, -18], className: 'trek-stop-label' });
        marker.bindPopup(detail).addTo(layer);
        visits.forEach(visit => stopMarkers.set(visit.number, marker));
    }

    manager.element?.closest('.treks-page')?.querySelectorAll('[data-trek-stage]').forEach(button => {
        button.addEventListener('click', () => {
            const stage = (trek.stages || []).find(stage => String(stage.id) === button.dataset.trekStage);
            if (!stage) return;
            const line = stageLines.get(String(stage.id));
            if (line) map.fitBounds(line.getBounds(), { padding: [50, 50], maxZoom: 15 });
            const marker = stopMarkers.get(stage.to_stop);
            if (!line && marker) map.setView(marker.getLatLng(), 13);
            marker?.openPopup();
            manager.element?.scrollIntoView?.({ block: 'nearest' });
        }, { signal: owner.signal });
    });

    // A map in a closed tab has no size to fit into yet; the tab fits it when it opens.
    const fit = () => { if (map.getSize?.().x < 60) return; const bounds = layer.getBounds(); if (bounds.isValid()) map.fitBounds(bounds, { padding: [25, 25], maxZoom: 14 }); };
    manager.fit = fit;
    fit();
    manager.notify(trek.routes ? 'Click a route to open it.' : 'Solid lines follow mapped paths; dashed lines are straight-line estimates.');

    return { destroy() { owner.abort(); layer.remove(); } };
}
