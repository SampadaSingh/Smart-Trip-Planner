import test from 'node:test';
import assert from 'node:assert/strict';
import { visibleRoadGeometry, initializeItineraryWorkspace } from '../../resources/js/maps/itinerary-workspace.js';

const route = { status: 'available', provider: 'osrm', distance: 12, geometry: { type: 'LineString', coordinates: [[83.98, 28.2], [83.99, 28.3]] } };

test('saved OSRM road geometry retains coordinate order for Leaflet', () => {
    assert.deepEqual(visibleRoadGeometry(route), [[28.2, 83.98], [28.3, 83.99]]);
});

test('unavailable, unsupported, invalid and missing routes never produce substitute lines', () => {
    for (const change of [{ status: 'unavailable' }, { status: 'estimated' }, { provider: 'other' }, { geometry: null }, { distance: null }, { distance: -1 }, { geometry: { type: 'LineString', coordinates: [[999, 28], [83, 28]] } }]) {
        assert.equal(visibleRoadGeometry({ ...route, ...change }), null);
    }
});

test('reported Lo Manthang to Jomsom 1524 km case is withheld without changing saved evidence', () => {
    const reference = { ...route, distance: 1524 };
    assert.equal(visibleRoadGeometry(reference), null);
    assert.equal(reference.distance, 1524);
    assert.equal(reference.geometry, route.geometry);
});

test('day changes, card and marker selection, exploration focus and mobile controls share one map', () => {
    const original = { document: globalThis.document, window: globalThis.window, IntersectionObserver: globalThis.IntersectionObserver, requestAnimationFrame: globalThis.requestAnimationFrame };
    const node = (dataset = {}) => ({ dataset, attributes: {}, classes: new Set(), classList: { toggle(key, on) { on ? this.owner.classes.add(key) : this.owner.classes.delete(key); } }, setAttribute(key, value) { this.attributes[key] = value; }, scrollIntoView() { this.scrolled = true; }, focus() { this.focused = true; } });
    const cards = ['s1', 's2', 'e1'].map(id => { const card = node({ itineraryCard: id }); card.classList.owner = card; card.button = node(); card.querySelector = () => card.button; return card; });
    const tabs = ['1', '2', 'explore'].map(id => node({ itineraryContext: id }));
    const panels = ['1', '2', 'explore'].map(id => node({ itineraryDay: id }));
    const controls = ['day', 'map'].map(id => node({ itineraryPanel: id }));
    let click, intersection;
    const root = { dataset: {}, addEventListener: (name, callback) => { click = callback; }, querySelector: () => node(), querySelectorAll: selector => selector.includes('data-itinerary-day="explore"') ? [cards[2]] : selector === '[data-itinerary-card]' ? cards : selector === '[data-itinerary-day]' ? panels : selector === '[data-itinerary-context]' ? tabs : controls };
    const created = [], lines = [];
    const layer = { addTo() { return this; }, clearLayers() {}, getBounds: () => ({ isValid: () => true }), remove() {} };
    const L = { featureGroup: () => layer, divIcon: options => options, polyline(points, options) { lines.push(options); return { addTo() {} }; }, marker(point, options) {
        const element = node(); element.classList.owner = element;
        const marker = { options, element, bindPopup(popup) { this.popup = popup; return this; }, addTo() { return this; }, on(name, callback) { this.click = callback; }, getElement: () => element, openPopup() { this.open = true; }, getLatLng: () => point };
        created.push(marker); return marker;
    } };
    const manager = { element: { closest: () => root }, config: { itinerary: { days: [
        { id: '1', color: '#167c68', stops: [{ id: 's1', number: 1, name: 'First', latitude: 28, longitude: 84, visited: true }, { id: 'meal', number: null, name: 'Lunch', latitude: 28, longitude: 84 }], routes: [route] },
        { id: '2', color: '#8054b3', stops: [{ id: 's2', number: 1, name: 'Second', latitude: 29, longitude: 84 }], routes: [] },
    ], explore: [{ id: 'e1', number: 1, name: 'Explore', latitude: 28, longitude: 84 }] } }, map: { fitBounds() {}, panTo() {}, invalidateSize() { this.invalidated = true; } }, notify() {} };
    try {
        globalThis.document = { createElement: tag => ({ tag, children: [], append(...items) { this.children.push(...items); }, addEventListener(name, callback) { this.onclick = callback; } }) };
        globalThis.window = { matchMedia: () => ({ matches: true }) };
        globalThis.IntersectionObserver = class { constructor(callback) { intersection = callback; } observe() {} disconnect() {} };
        globalThis.requestAnimationFrame = callback => callback();
        const workspace = initializeItineraryWorkspace(L, manager);
        assert.match(created[0].options.icon.className, /is-visited/); assert.match(created[0].options.icon.className, /is-stop/);
        assert.equal(lines[0].color, '#167c68');
        assert.equal(created.length, 1, 'breaks have no pin');
        const press = button => click({ target: { closest: () => button } });
        press(node({ itinerarySelect: 's1' }));
        assert.equal(cards[0].button.attributes['aria-pressed'], 'true');
        assert.equal(created[0].element.classes.has('is-selected'), true);
        press(tabs[1]);
        assert.equal(panels[0].hidden, true); assert.equal(panels[1].hidden, false);
        assert.match(created[1].options.icon.html, /#8054b3/);
        assert.match(created[1].options.icon.html, />1<\/span>/);
        created[1].click(); assert.equal(cards[1].button.attributes['aria-pressed'], 'true');
        assert.equal(cards[1].scrolled, undefined, 'compact marker taps keep the map visible');
        assert.equal(created[1].popup.children[1].textContent, 'Scheduled stop in this itinerary');
        root.dataset.mobilePanel = 'map';
        created[1].popup.children[2].onclick();
        assert.equal(root.dataset.mobilePanel, 'day'); assert.equal(cards[1].scrolled, true); assert.equal(cards[1].button.focused, true);
        press(tabs[2]); assert.match(created[2].options.icon.className, /is-explore/);
        intersection([{ isIntersecting: true, intersectionRatio: 1, target: cards[2] }]);
        assert.equal(cards[2].button.attributes['aria-pressed'], 'true');
        press(controls[1]); assert.equal(root.dataset.mobilePanel, 'map'); assert.equal(manager.map.invalidated, true);
        press(tabs[0]); assert.equal(root.dataset.mobilePanel, 'day'); assert.equal(controls[0].attributes['aria-pressed'], 'true');
        press(controls[0]); assert.equal(root.dataset.mobilePanel, 'day');
        workspace.destroy();
    } finally { Object.assign(globalThis, original); }
});

test('saved trip choices use outlined pins and reveal their list entry on desktop', () => {
    const original = { document: globalThis.document, window: globalThis.window, requestAnimationFrame: globalThis.requestAnimationFrame };
    const node = (dataset = {}) => ({ dataset, attributes: {}, classes: new Set(), classList: { toggle(key, on) { on ? this.owner.classes.add(key) : this.owner.classes.delete(key); } }, setAttribute(key, value) { this.attributes[key] = value; }, scrollIntoView() { this.scrolled = true; }, focus() { this.focused = true; } });
    const card = node({ itineraryCard: 'choice-7' }); card.classList.owner = card; card.button = node(); card.querySelector = () => card.button;
    const root = { dataset: {}, addEventListener() {}, querySelector: () => node(), querySelectorAll: selector => selector === '[data-itinerary-card]' ? [card] : [] };
    const created = [];
    const layer = { addTo() { return this; }, clearLayers() {}, getBounds: () => ({ isValid: () => true }), remove() {} };
    const L = { featureGroup: () => layer, divIcon: options => options, polyline() { throw new Error('saved choices must not draw route lines'); }, marker(point, options) {
        const element = node(); element.classList.owner = element;
        const marker = { options, element, bindPopup(popup) { this.popup = popup; return this; }, addTo() { return this; }, on(name, callback) { this.click = callback; }, getElement: () => element, openPopup() {}, getLatLng: () => point };
        created.push(marker); return marker;
    } };
    const manager = { element: { closest: () => root }, config: { itinerary: { days: [{ id: 'trip', kind: 'choices', color: '#167c68', stops: [{ id: 'choice-7', number: 1, name: 'Saved', latitude: 27.7, longitude: 85.3 }] }], explore: [] } }, map: { fitBounds() {}, panTo() {}, invalidateSize() {} }, notify() {} };
    try {
        globalThis.document = { createElement: () => ({ children: [], append(...items) { this.children.push(...items); }, addEventListener() {} }) };
        globalThis.window = { matchMedia: () => ({ matches: false }) };
        globalThis.requestAnimationFrame = callback => callback();
        const workspace = initializeItineraryWorkspace(L, manager);
        assert.match(created[0].options.icon.className, /is-choice/);
        assert.match(created[0].options.icon.html, /border-color:#167c68/);
        assert.equal(created[0].popup.children[1].textContent, 'Saved choice · not yet scheduled');
        created[0].click();
        assert.equal(card.scrolled, true); assert.equal(card.button.focused, true);
        assert.equal(card.button.attributes['aria-pressed'], 'true');
        workspace.destroy();
    } finally { Object.assign(globalThis, original); }
});

test('legs without road geometry are joined in visit order by dotted lines of the day colour', () => {
    const original = { window: globalThis.window };
    const stop = (id, latitude, longitude) => ({ id, number: null, latitude, longitude });
    const a = stop('a', 28, 84), b = stop('b', 28.1, 84.1), unlocated = stop('c', null, null), d = stop('d', 28.2, 84.2);
    const leg = (from, to, status = 'estimated') => ({ points: [from, to], status });
    const lines = [], removed = [];
    let click;
    const root = { dataset: {}, addEventListener: (name, callback) => { click = callback; }, querySelector: () => null, querySelectorAll: () => [] };
    const layer = { addTo() { return this; }, clearLayers() { lines.length = 0; }, getBounds: () => ({ isValid: () => true }), removeLayer: line => removed.push(line), remove() {} };
    const L = { featureGroup: () => layer, polyline(points, options) { lines.push({ points, options }); return { addTo() {} }; } };
    const manager = { element: { closest: () => root }, config: { itinerary: { days: [
        { id: '1', color: '#167c68', stops: [], routes: [leg(a, b), leg(b, unlocated), leg(unlocated, d), leg(d, d)] },
        { id: '2', color: '#8054b3', stops: [], routes: [] },
    ], explore: [] } }, map: { fitBounds() {} }, notify() {} };
    try {
        globalThis.window = { matchMedia: () => ({ matches: false }) };
        const workspace = initializeItineraryWorkspace(L, manager);
        assert.deepEqual(lines.map(line => line.points), [[[28, 84], [28.1, 84.1]], [[28.1, 84.1], [28.2, 84.2]]], 'a stop without coordinates is bridged');
        assert.ok(lines.every(line => line.options.className === 'itinerary-straight-line' && line.options.color === '#167c68' && line.options.dashArray));
        click({ target: { closest: () => ({ dataset: { itineraryContext: '2' } }) } });
        assert.equal(lines.length, 0, 'a day without legs has no connectors');
        workspace.destroy?.();
    } finally { Object.assign(globalThis, original); }
});
