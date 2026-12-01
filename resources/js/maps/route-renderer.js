export function routeCoordinates(geometry) {
    if (geometry?.type !== 'LineString' || !Array.isArray(geometry.coordinates) || geometry.coordinates.length < 2 || geometry.coordinates.length > 20000) throw new Error('Route geometry is unavailable.');
    return geometry.coordinates.map((coordinate) => {
        if (!Array.isArray(coordinate) || coordinate.length < 2 || !Number.isFinite(coordinate[0]) || !Number.isFinite(coordinate[1]) || Math.abs(coordinate[0]) > 180 || Math.abs(coordinate[1]) > 90) throw new Error('The route geometry is invalid.');
        return [coordinate[1], coordinate[0]];
    });
}

export function createRouteRenderer(L, map) {
    let line = null;
    return {
        show(geometry) {
            const coordinates = routeCoordinates(geometry);
            this.clear();
            line = L.polyline(coordinates, { color: '#167c68', weight: 5, opacity: 0.9 }).addTo(map);
            map.fitBounds(line.getBounds(), { padding: [28, 28], maxZoom: 16 });
        },
        clear() { if (line) { map.removeLayer(line); line = null; } },
    };
}
