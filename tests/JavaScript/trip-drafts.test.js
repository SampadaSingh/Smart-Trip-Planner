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

const buttons = (detail) => detail.children.flatMap((child) => [child, ...(child.children || [])]);

function workspace(run, dates = []) {
    const originals = Object.fromEntries(['fetch', 'document', 'FormData'].map((key) => [key, globalThis[key]]));
    const selectors = new Map();
    for (const name of ['place-search', 'place-list', 'place-pagination', 'search-status', 'selected-detail', 'suggestions', 'route-stops', 'route-status', 'route-clear', 'route-form', 'day-tabs', 'day-date']) selectors.set(`[data-${name}]`, new ElementDouble());
    selectors.get('[data-place-search]').elements = { q: new ElementDouble() };
    const root = new ElementDouble(); root.querySelector = (key) => selectors.get(key); root.querySelectorAll = () => []; root.hasAttribute = () => false;
    const stop = (id, name) => ({ id, attraction_id: id, name, record_type: 'attraction', latitude: 27.7, longitude: 85.3, is_selected: true, preference_type: 'preferred', readiness: { ready: true } });
    const selected = [stop(1, 'Museum'), stop(2, 'Garden')];
    if (dates.length) selected.forEach((stop, index) => { stop.visit_date = dates[index]; });
    const requests = [];
    const mapListeners = new Map();
    const markerSelections = [];
    const manager = { config: { places: [], routeUrl: '/preview', trip: { stopsUrl: '/trip/stops', selection: { input_revision: 4, stops: selected }, routeType: 'return_to_start', start: { latitude: 27.71, longitude: 85.31 } } }, markers: { select(id) { markerSelections.push(id); } }, route: { clear() {}, show() {} }, map: { on(name, callback) { mapListeners.set(name, callback); }, off(name) { mapListeners.delete(name); } } };
    manager.config.trip.dates = dates;
    manager.markers.setRoutePoints = (points, color) => { manager.dayMarkers = { points, color }; };
    globalThis.document = { createElement: () => new ElementDouble(), querySelector: () => ({ content: 'fixture-csrf' }) };
    globalThis.FormData = class { get() { return 'driving'; } };
    let respond = () => ({ ok: true, json: async () => ({ input_revision: 5, stops: [...selected].reverse() }) });
    globalThis.fetch = async (url, options) => { requests.push({ url, ...options, payload: JSON.parse(options.body) }); return respond(); };
    const discovery = initializeDiscovery(root, manager);
    return Promise.resolve().then(() => run({ root, selectors, manager, mapListeners, markerSelections, requests, selected, respond: (callback) => { respond = callback; } })).finally(() => {
        discovery.destroy();
        for (const [key, value] of Object.entries(originals)) { if (value === undefined) delete globalThis[key]; else globalThis[key] = value; }
    });
}

test('a map background click dismisses place details and another marker opens its own details', () => workspace(async ({ root, selectors, mapListeners, markerSelections }) => {
    const detail = selectors.get('[data-selected-detail]');
    const first = { id: 10, record_type: 'attraction', name: 'First place', latitude: 27.7, longitude: 85.3 };
    const second = { id: 11, record_type: 'attraction', name: 'Second place', latitude: 27.8, longitude: 85.4 };

    root.listeners.get('map:select')({ detail: { place: first } });
    assert.equal(detail.hidden, false);
    assert.equal(detail.children[1].textContent, 'First place');

    mapListeners.get('click')();
    assert.equal(detail.hidden, true);
    assert.equal(markerSelections.at(-1), null);

    root.listeners.get('map:select')({ detail: { place: second } });
    assert.equal(detail.hidden, false);
    assert.equal(detail.children[1].textContent, 'Second place');
}));

test('dated day tabs isolate stops and clearing one day preserves the other day', () => workspace(async ({ selectors, manager, requests, selected, respond }) => {
    const list = selectors.get('[data-route-stops]');
    assert.equal(list.children.length, 1);
    assert.match(list.children[0].children[0].textContent, /Museum/);
    const firstColor = manager.dayMarkers.color;
    const tabs = selectors.get('[data-day-tabs]').children;
    assert.equal(tabs[1].children[1].textContent, 'Fri 12/11');
    tabs[1].listeners.get('click')();
    assert.equal(selectors.get('[data-day-date]').textContent, 'Day 2 · 2026/12/11');
    assert.equal(tabs[1].tabIndex, 0);
    assert.equal(tabs[0].tabIndex, -1);
    assert.equal(list.children.length, 1);
    assert.match(list.children[0].children[0].textContent, /Garden.*Origin/);
    assert.equal(manager.dayMarkers.points[0].id, 'attraction:2');
    assert.notEqual(manager.dayMarkers.color, firstColor);
    respond(() => ({ ok: true, json: async () => ({ input_revision: 5, stops: [selected[0]] }) }));
    await selectors.get('[data-route-clear]').listeners.get('click')();
    assert.deepEqual(requests[0].payload.stops.map((stop) => [stop.attraction_id, stop.visit_date]), [[1, '2026-12-10']]);
    assert.equal(list.children.length, 0);
    tabs[1].listeners.get('keydown')({ key: 'ArrowLeft', preventDefault() {} });
    assert.equal(list.children.length, 1);
    assert.equal(manager.dayMarkers.color, firstColor);
}, ['2026-12-10', '2026-12-11']));

test('long place descriptions offer a short preview and an expandable full description', () => workspace(async ({ root, selectors }) => {
    const description = 'A reviewed description of the place and its setting. '.repeat(8);
    root.listeners.get('map:select')({ detail: { place: { id: 12, record_type: 'attraction', name: 'Place', latitude: 27.7, longitude: 85.3, description } } });
    const detail = selectors.get('[data-selected-detail]');
    const preview = detail.children.find((child) => child.className === 'planner-detail-description');
    assert.ok(preview.textContent.length < description.length);
    const toggle = () => buttons(detail).find((child) => child.className === 'text-link planner-detail-toggle');
    assert.equal(toggle().textContent, 'Full details');
    toggle().listeners.get('click')();
    const about = detail.children.find((child) => child.className === 'planner-detail-section');
    assert.equal(about.children[1].textContent, description);
    assert.equal(toggle().textContent, 'Back to summary');
    toggle().listeners.get('click')();
    assert.equal(detail.children.some((child) => child.className === 'planner-detail-section'), false);
}));

test('moving a persisted stop submits the expected revision and keeps boundary arrows disabled after saving', () => workspace(async ({ selectors, requests }) => {
    const list = selectors.get('[data-route-stops]');
    assert.equal(list.children[0].children.find((child) => child.textContent === 'Move up').disabled, true);
    await list.children[0].children.find((child) => child.textContent === 'Move down').listeners.get('click')();
    assert.equal(requests[0].method, 'PUT');
    assert.equal(requests[0].payload.input_revision, 4);
    assert.deepEqual(requests[0].payload.stops.map((stop) => stop.attraction_id), [2, 1]);
    assert.match(list.children[0].children[0].textContent, /Garden/);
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

test('removing a saved attraction makes its open Explore card available to add again', () => workspace(async ({ root, selectors, selected, respond, requests }) => {
    const detail = selectors.get('[data-selected-detail]');
    root.listeners.get('map:select')({ detail: { place: selected[0] } });
    assert.equal(buttons(detail).find((child) => child.textContent === 'Added to trip').disabled, true);
    respond(() => ({ ok: true, json: async () => ({ input_revision: 5, stops: [selected[1]] }) }));

    await selectors.get('[data-route-stops]').children[0].children.find((child) => child.textContent === 'Remove').listeners.get('click')();

    const add = buttons(detail).find((child) => child.textContent === 'Select place');
    assert.equal(add.disabled, false);
    assert.equal(buttons(detail).some((child) => child.textContent === 'Added to trip'), false);
    respond(() => ({ ok: true, json: async () => ({ input_revision: 6, stops: selected }) }));
    await add.listeners.get('click')();
    assert.deepEqual(requests.at(-1).payload.stops.map((stop) => stop.attraction_id), [2, 1]);
    assert.equal(buttons(detail).find((child) => child.textContent === 'Added to trip').disabled, true);
}));

test('road previews follow only numbered selected stops even for a return trip', () => workspace(async ({ selectors, requests, respond }) => {
    respond(() => ({ ok: true, json: async () => ({ data: { geometry: {}, distance_meters: 1000, duration_seconds: 600, provider: 'fixture', profile: 'driving', retrieved_at: 'fixture' } }) }));
    await selectors.get('[data-route-form]').listeners.get('submit')({ preventDefault() {}, currentTarget: {} });
    assert.equal(requests[0].url, '/preview');
    assert.equal(requests[0].payload.points.length, 2);
    assert.deepEqual(requests[0].payload.points.map((point) => point.id), ['attraction:1', 'attraction:2']);
    assert.equal(selectors.get('[data-route-stops]').children.length, 2);
}));

test('source places cannot enter trip storage and duplicate attraction clicks do not submit writes', () => workspace(async ({ root, selectors, requests, selected }) => {
    const detail = selectors.get('[data-selected-detail]');
    root.listeners.get('map:select')({ detail: { place: { id: 999, record_type: 'source_place', name: 'Source', latitude: 27, longitude: 85 } } });
    assert.equal(buttons(detail).some((child) => child.textContent === 'Select place'), false);
    root.listeners.get('map:select')({ detail: { place: selected[0] } });
    assert.equal(buttons(detail).find((child) => child.textContent === 'Added to trip').disabled, true);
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
    await buttons(selectors.get('[data-selected-detail]')).find((child) => child.textContent === 'Select place').listeners.get('click')();
    assert.equal(selectors.get('[data-route-stops]').children.length, 3);
    assert.deepEqual(requests[0].payload.stops.map((stop) => stop.attraction_id), [1, 2, 3]);
    await selectors.get('[data-route-stops]').children[2].children.find((child) => child.textContent === 'Move up').listeners.get('click')();
    assert.deepEqual(requests[1].payload.stops.map((stop) => stop.attraction_id), [1, 3, 2]);
    await selectors.get('[data-route-form]').listeners.get('submit')({ preventDefault() {}, currentTarget: {} });
    assert.deepEqual(requests[2].payload.points.map((point) => point.id), ['attraction:1', 'attraction:3', 'attraction:2']);
    assert.equal(requests[2].payload.profile, 'driving');
    await selectors.get('[data-route-stops]').children[1].children.find((child) => child.textContent === 'Remove').listeners.get('click')();
    assert.deepEqual(requests[3].payload.stops.map((stop) => stop.attraction_id), [1, 2]);
    assert.equal(selectors.get('[data-route-stops]').children.length, 2);
}));
