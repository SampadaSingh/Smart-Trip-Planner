import test from 'node:test';
import assert from 'node:assert/strict';
import { addBasemap } from '../../resources/js/maps/basemap.js';

function fixture() {
    const layers = [];
    const map = {};
    const notice = { textContent: 'Loading map.' };
    const owner = new AbortController();
    function layer(options) {
        const events = new Map();
        const sdkEvents = new Map();
        const result = {
            options, events, sdkEvents,
            on(name, callback) { events.set(name, callback); return this; },
            once(name, callback) { events.set(name, callback); return this; },
            addTo(target) { assert.equal(target, map); layers.push(this); return this; },
            remove() { layers.splice(layers.indexOf(this), 1); },
            getMaptilerSDKMap() { return { on: (name, callback) => sdkEvents.set(name, callback) }; },
        };
        return result;
    }
    const L = { tileLayer: (url, options) => layer({ url, ...options }) };
    const sdk = {
        MaptilerLayer: class { constructor(options) { return layer(options); } },
        Language: { ENGLISH: 'en' },
    };
    return { L, map, notice, owner, layers, sdk };
}

test('the vector basemap requests English and handles SDK readiness and errors', async () => {
    const f = fixture();
    const layer = await addBasemap(f.L, f.map, { provider: 'maptiler', api_key: 'test-key' }, f.notice, f.owner.signal, async () => f.sdk);
    assert.equal(layer.options.apiKey, 'test-key');
    assert.equal(layer.options.style, 'https://api.maptiler.com/maps/streets-v4/style.json');
    assert.equal(layer.options.language, 'en');
    assert.equal(layer.options.space, false);
    assert.equal(layer.options.halo, false);
    assert.equal(f.layers.length, 1);
    layer.events.get('ready')();
    assert.match(f.notice.textContent, /Select a place/);
    layer.sdkEvents.get('error')();
    assert.match(f.notice.textContent, /English map could not be loaded/);
    f.owner.abort();
    f.notice.textContent = 'Closed';
    layer.sdkEvents.get('error')();
    assert.equal(f.notice.textContent, 'Closed');
});

for (const provider of ['maptiler', 'raster']) {
    test(`${provider} without an English layer keeps the configured raster map usable`, async () => {
        const f = fixture();
        const layer = await addBasemap(f.L, f.map, { provider, api_key: provider === 'raster' ? 'unused-key' : '', url: 'https://tiles.test/{z}/{x}/{y}.png', attribution: 'Test attribution', max_zoom: 18 }, f.notice, f.owner.signal, async () => { assert.fail('Raster maps must not load the vector SDK'); });
        assert.equal(layer.options.url, 'https://tiles.test/{z}/{x}/{y}.png');
        assert.equal(layer.options.attribution, 'Test attribution');
        assert.equal(layer.options.maxZoom, 18);
        layer.events.get('load')();
        assert.match(f.notice.textContent, provider === 'maptiler' ? /English map labels are not configured/ : /Select a place/);
        layer.events.get('tileerror')();
        assert.match(f.notice.textContent, /Some map tiles are unavailable/);
    });
}

test('a failed SDK import or WebGL initialization falls back to the standard map', async () => {
    for (const load of [async () => { throw new Error('Network failure'); }, async () => ({ MaptilerLayer: class { constructor() { throw new Error('WebGL unavailable'); } }, Language: { ENGLISH: 'en' } })]) {
        const f = fixture();
        const layer = await addBasemap(f.L, f.map, { api_key: 'test-key' }, f.notice, f.owner.signal, load);
        assert.match(layer.options.url, /tile.openstreetmap.org/);
        assert.match(f.notice.textContent, /English map is unavailable/);
        assert.equal(f.layers.length, 1);
    }
});

test('an SDK import finishing after map destruction cannot add a layer or update the notice', async () => {
    const f = fixture();
    let finish;
    const pending = addBasemap(f.L, f.map, { api_key: 'test-key' }, f.notice, f.owner.signal, () => new Promise((resolve) => { finish = resolve; }));
    f.owner.abort();
    finish(f.sdk);
    assert.equal(await pending, null);
    assert.equal(f.layers.length, 0);
    assert.equal(f.notice.textContent, 'Loading map.');
});
