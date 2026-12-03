import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeDiscovery } from '../../resources/js/maps/discovery.js';

class ElementDouble {
    constructor() { this.listeners = new Map(); this.children = []; this.dataset = {}; this.classList = { toggle() {}, add() {} }; this.textContent = ''; }
    addEventListener(name, callback) { this.listeners.set(name, callback); }
    append(...children) { this.children.push(...children); }
    replaceChildren(...children) { this.children = children; }
    querySelectorAll() { return []; }
    setAttribute() {}
    focus() {}
}

function workspace(run) {
    const originals = Object.fromEntries(['fetch', 'document', 'FormData'].map((key) => [key, globalThis[key]]));
    const selectors = new Map();
    for (const name of ['place-search', 'place-list', 'place-pagination', 'search-status', 'selected-detail', 'suggestions', 'route-stops', 'route-status', 'route-clear', 'route-form']) selectors.set(`[data-${name}]`, new ElementDouble());
    selectors.get('[data-place-search]').elements = { q: new ElementDouble() };
    const root = new ElementDouble(); root.querySelector = (key) => selectors.get(key); root.querySelectorAll = () => []; root.hasAttribute = () => false;
    const stop = (id, name) => ({ id, attraction_id: id, name, record_type: 'attraction', latitude: 27.7, longitude: 85.3, is_selected: true, preference_type: 'preferred', readiness: { ready: true } });
    const selected = [stop(1, 'Museum'), stop(2, 'Garden')];
    const requests = [];
    const manager = { config: { places: [], routeUrl: '/preview', trip: { stopsUrl: '/trip/stops', selection: { input_revision: 4, stops: selected }, routeType: 'return_to_start', start: { latitude: 27.71, longitude: 85.31 } } }, markers: { select() {} }, route: { clear() {}, show() {} }, map: { on() {}, off() {} } };
    globalThis.document = { createElement: () => new ElementDouble(), querySelector: () => ({ content: 'fixture-csrf' }) };
    globalThis.FormData = class { get() { return 'driving'; } };
    let respond = () => ({ ok: true, json: async () => ({ input_revision: 5, stops: [...selected].reverse() }) });
    globalThis.fetch = async (url, options) => { requests.push({ url, ...options, payload: JSON.parse(options.body) }); return respond(); };
    const discovery = initializeDiscovery(root, manager);
    return Promise.resolve().then(() => run({ root, selectors, manager, requests, selected, respond: (callback) => { respond = callback; } })).finally(() => {
        discovery.destroy();
        for (const [key, value] of Object.entries(originals)) { if (value === undefined) delete globalThis[key]; else globalThis[key] = value; }
    });
}

test('moving a persisted stop submits the expected revision and keeps boundary arrows disabled after saving', () => workspace(async ({ selectors, requests }) => {
    const list = selectors.get('[data-route-stops]');
    assert.equal(list.children[0].children.find((child) => child.textContent === 'Move up').disabled, true);
    await list.children[0].children.find((child) => child.textContent === 'Move down').listeners.get('click')();
    assert.equal(requests[0].method, 'PUT');
    assert.equal(requests[0].payload.input_revision, 4);
    assert.deepEqual(requests[0].payload.stops.map((stop) => stop.attraction_id), [2, 1]);
    assert.match(list.children[0].textContent, /Garden/);
    assert.equal(list.children[0].children.find((child) => child.textContent === 'Move up').disabled, true);
    assert.equal(list.children[1].children.find((child) => child.textContent === 'Move down').disabled, true);
}));

test('a stale save preserves the visible stops and blocks further writes until reload', () => workspace(async ({ selectors, requests, respond }) => {
    respond(() => ({ ok: false, status: 409, json: async () => ({ message: 'Conflict' }) }));
    await selectors.get('[data-route-clear]').listeners.get('click')();
    assert.equal(selectors.get('[data-route-stops]').children.length, 2);
    assert.match(selectors.get('[data-route-status]').textContent, /Reload before editing/);
    assert.equal(selectors.get('[data-route-clear]').disabled, true);
    await selectors.get('[data-route-clear]').listeners.get('click')();
    assert.equal(requests.length, 1);
}));

test('return previews include the trip origin at both ends without changing persisted selections', () => workspace(async ({ selectors, requests, respond }) => {
    respond(() => ({ ok: true, json: async () => ({ data: { geometry: {}, distance_meters: 1000, duration_seconds: 600, provider: 'fixture', profile: 'driving', retrieved_at: 'fixture' } }) }));
    await selectors.get('[data-route-form]').listeners.get('submit')({ preventDefault() {}, currentTarget: {} });
    assert.equal(requests[0].url, '/preview');
    assert.equal(requests[0].payload.points.length, 4);
    assert.deepEqual(requests[0].payload.points[0], { latitude: 27.71, longitude: 85.31 });
    assert.deepEqual(requests[0].payload.points[3], requests[0].payload.points[0]);
    assert.equal(selectors.get('[data-route-stops]').children.length, 2);
}));

test('source places cannot enter trip storage and duplicate attraction clicks do not submit writes', () => workspace(async ({ root, selectors, requests, selected }) => {
    const detail = selectors.get('[data-selected-detail]');
    root.listeners.get('map:select')({ detail: { place: { id: 999, record_type: 'source_place', name: 'Source', latitude: 27, longitude: 85 } } });
    await detail.children.find((child) => child.textContent === 'Save trip stop').listeners.get('click')();
    assert.match(selectors.get('[data-route-status]').textContent, /administrator promotion/);
    root.listeners.get('map:select')({ detail: { place: selected[0] } });
    await detail.children.find((child) => child.textContent === 'Save trip stop').listeners.get('click')();
    assert.match(selectors.get('[data-route-status]').textContent, /already selected/);
    assert.equal(requests.length, 0);
}));

test('search selection can add, reorder, route, and remove a saved stop', () => workspace(async ({ root, selectors, requests, selected, respond, manager }) => {
    const added = { id: 3, attraction_id: 3, record_type: 'attraction', name: 'New place', latitude: 27.72, longitude: 85.32, is_selected: true, preference_type: 'preferred', readiness: { ready: true } };
    let revision = 4;
    respond(() => {
        const request = requests.at(-1);
        if (request.url === '/preview') return { ok: true, json: async () => ({ data: { geometry: {}, waypoints: [], distance_meters: 1500, duration_seconds: 600, provider: 'osrm', profile: 'driving', retrieved_at: 'now' } }) };
        const stops = request.payload.stops.map((row) => ({ ...[...selected, added].find((stop) => stop.id === row.attraction_id), ...row }));
        return { ok: true, json: async () => ({ input_revision: ++revision, stops }) };
    });
    root.listeners.get('map:select')({ detail: { place: added } });
    await selectors.get('[data-selected-detail]').children.find((child) => child.textContent === 'Save trip stop').listeners.get('click')();
    assert.equal(selectors.get('[data-route-stops]').children.length, 3);
    assert.deepEqual(requests[0].payload.stops.map((stop) => stop.attraction_id), [1, 2, 3]);
    await selectors.get('[data-route-stops]').children[2].children.find((child) => child.textContent === 'Move up').listeners.get('click')();
    assert.deepEqual(requests[1].payload.stops.map((stop) => stop.attraction_id), [1, 3, 2]);
    await selectors.get('[data-route-form]').listeners.get('submit')({ preventDefault() {}, currentTarget: {} });
    assert.deepEqual(requests[2].payload.points.slice(1, 4).map((point) => point.id), ['attraction:1', 'attraction:3', 'attraction:2']);
    assert.equal(requests[2].payload.profile, 'driving');
    await selectors.get('[data-route-stops]').children[1].children.find((child) => child.textContent === 'Remove').listeners.get('click')();
    assert.deepEqual(requests[3].payload.stops.map((stop) => stop.attraction_id), [1, 2]);
    assert.equal(selectors.get('[data-route-stops]').children.length, 2);
}));
