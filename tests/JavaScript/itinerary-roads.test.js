import test from 'node:test';
import assert from 'node:assert/strict';
import { createItineraryRoadLoader } from '../../resources/js/maps/itinerary-roads.js';

const route = { status: 'available', provider: 'osrm', profile: 'driving', distance: 10, points: [{ latitude: 28, longitude: 84 }, { latitude: 28.1, longitude: 84.1 }] };
const road = { provider: 'osrm', profile: 'driving', distance_type: 'road', distance_meters: 10000, duration_seconds: 900, geometry: { type: 'LineString', coordinates: [[84, 28], [84.1, 28.1]] } };

test('consecutive road requests reuse cached geometry across day switches without altering evidence', async () => {
    const original = globalThis.document;
    globalThis.document = { querySelector: () => ({ content: 'test-token' }) };
    let calls = 0;
    try {
        const load = createItineraryRoadLoader('/existing-route', new AbortController().signal, async (url, options) => {
            calls++;
            assert.deepEqual(JSON.parse(options.body), { points: route.points, profile: 'driving' });
            return { ok: true, json: async () => ({ data: road }) };
        });
        const [first, second] = await Promise.all([load(route), load(route)]);
        assert.equal(first, second); assert.equal(calls, 1);
        assert.equal(route.geometry, undefined);
        assert.equal(route.distance, 10);
    } finally { globalThis.document = original; }
});

test('missing endpoints and unsupported saved legs never issue routing requests', async () => {
    const load = createItineraryRoadLoader('/existing-route', new AbortController().signal, () => assert.fail('must not fetch'));
    for (const change of [{ status: 'unavailable' }, { provider: 'trekking' }, { distance: 1524 }, { points: [null, null] }, { points: [{ latitude: 999, longitude: 84 }, route.points[1]] }]) {
        await assert.rejects(load({ ...route, ...change }));
    }
});

test('provider failure and misleading geometry remain explicit errors rather than substitute lines', async () => {
    const original = globalThis.document;
    globalThis.document = { querySelector: () => ({ content: 'test-token' }) };
    try {
        for (const response of [
            { ok: false, json: async () => ({ message: 'No supported road connection.' }) },
            { ok: true, json: async () => ({ data: { ...road, geometry: null } }) },
            { ok: true, json: async () => ({ data: { ...road, distance_meters: 1524000 } }) },
        ]) {
            const load = createItineraryRoadLoader('/existing-route', new AbortController().signal, async () => response);
            await assert.rejects(load(route));
        }
    } finally { globalThis.document = original; }
});

test('a saved walking path accepts only a path from the path router', async () => {
    const original = globalThis.document;
    globalThis.document = { querySelector: () => ({ content: 'test-token' }) };
    const walk = { ...route, provider: 'osrm_foot', profile: 'walking' };
    const loader = data => createItineraryRoadLoader('/existing-route', new AbortController().signal, async () => ({ ok: true, json: async () => ({ data }) }));
    try {
        const path = { ...road, provider: 'osrm_foot', profile: 'walking', distance_type: 'path' };
        assert.equal(await loader(path)(walk), path);
        await assert.rejects(loader({ ...path, distance_type: 'road' })(walk));
        await assert.rejects(loader(road)(walk));
    } finally { globalThis.document = original; }
});
