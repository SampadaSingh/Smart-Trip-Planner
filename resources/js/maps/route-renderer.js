export function routeCoordinates(geometry) {
    if (geometry?.type !== 'LineString' || !Array.isArray(geometry.coordinates) || geometry.coordinates.length < 2 || geometry.coordinates.length > 20000) throw new Error('Route geometry is unavailable.');
    return geometry.coordinates.map((coordinate) => {
        if (!Array.isArray(coordinate) || coordinate.length < 2 || !Number.isFinite(coordinate[0]) || !Number.isFinite(coordinate[1]) || Math.abs(coordinate[0]) > 180 || Math.abs(coordinate[1]) > 90) throw new Error('The route geometry is invalid.');
        return [coordinate[1], coordinate[0]];
    });
}

export function createRouteRenderer(L, map) {
    let line = null;
    let connectors = [];
    return {
        show(geometry, requestedPoints = [], waypoints = []) {
            const coordinates = routeCoordinates(geometry);
            this.clear();
            line = L.polyline(coordinates, { color: '#167c68', weight: 5, opacity: 0.9 }).addTo(map);
            requestedPoints.forEach((point, index) => {
                const waypoint = waypoints[index];
                if (!waypoint || point?.latitude == null || point?.longitude == null) return;
                const snapped = Array.isArray(waypoint.location)
                    ? [Number(waypoint.location[1]), Number(waypoint.location[0])]
                    : [Number(waypoint.latitude), Number(waypoint.longitude)];
                const original = [Number(point.latitude), Number(point.longitude)];
                if (!snapped.every(Number.isFinite) || !original.every(Number.isFinite)) return;
                if (Math.abs(original[0] - snapped[0]) < 0.00001 && Math.abs(original[1] - snapped[1]) < 0.00001) return;
                connectors.push(L.polyline([original, snapped], { color: '#167c68', weight: 2, opacity: 0.6, dashArray: '4 5' }).addTo(map));
            });
            map.fitBounds(line.getBounds(), { padding: [28, 28], maxZoom: 16 });
        },
        clear() { if (line) { map.removeLayer(line); line = null; } connectors.forEach((connector) => map.removeLayer(connector)); connectors = []; },
    };
}
