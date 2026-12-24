import { routeCoordinates } from './route-renderer.js';

const types = { osrm: 'road', osrm_foot: 'path' };

export function createItineraryRoadLoader(url, signal, fetcher = (...args) => fetch(...args)) {
    const cache = new Map();
    return async route => {
        if (route.status !== 'available' || !types[route.provider] || !url) throw new Error(route.notes || 'This leg has no supported road route.');
        if (Number(route.distance) > 1000) throw new Error('The saved road result exceeds 1,000 km and is withheld for review.');
        const points = route.points;
        if (!Array.isArray(points) || points.length !== 2 || points.some(point => point?.latitude == null || point?.longitude == null || !Number.isFinite(Number(point.latitude)) || !Number.isFinite(Number(point.longitude)) || Math.abs(Number(point.latitude)) > 90 || Math.abs(Number(point.longitude)) > 180)) throw new Error('Saved endpoint coordinates are unavailable for this road leg.');
        const payload = { points: points.map(point => ({ latitude: Number(point.latitude), longitude: Number(point.longitude) })), profile: route.profile };
        const key = JSON.stringify(payload);
        if (!cache.has(key)) cache.set(key, (async () => {
            const response = await fetcher(url, { method: 'POST', signal, credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: key });
            const body = await response.json();
            if (!response.ok) throw new Error(body.message || 'Road routing is unavailable.');
            const result = body.data;
            routeCoordinates(result.geometry);
            if (result.provider !== route.provider || result.distance_type !== types[route.provider] || result.profile !== route.profile || !Number.isFinite(result.distance_meters) || result.distance_meters < 0 || result.distance_meters > 1000000 || !Number.isFinite(result.duration_seconds) || result.duration_seconds < 0) throw new Error('The provider returned an unsupported or unusually long road result.');
            return result;
        })());
        return cache.get(key);
    };
}
