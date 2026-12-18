import test from 'node:test';
import assert from 'node:assert/strict';
import { groupTrekStops, initializeTrekMap } from '../../resources/js/maps/trek-map.js';

test('trek markers preserve return visit numbers and label every itinerary location', () => {
    const stops = [
        { number: 1, name: 'Bandipur', lat: 27.93, lng: 84.40, day: 1, kind: 'Departure' },
        { number: 2, name: 'Siddha Cave', lat: 27.95, lng: 84.42, day: 1, kind: 'Arrival' },
        { number: 3, name: 'Bandipur', lat: 27.93, lng: 84.40, day: 1, kind: 'Arrival' },
    ];
    assert.deepEqual(groupTrekStops(stops).map(group => group.map(stop => stop.number)), [[1, 3], [2]]);
    const markers = []; const lines = []; const focused = [];
    const layer = { addTo() { return this; }, getBounds: () => ({ isValid: () => true }), remove() {} };
    const L = {
        featureGroup: () => layer, divIcon: options => options,
        marker: (coords, options) => {
            const marker = { coords, options, bindTooltip(text, opts) { this.label = text; this.labelOptions = opts; return this; }, bindPopup(text) { this.popup = text; return this; }, addTo() { markers.push(this); return this; }, openPopup() { focused.push(this); } };
            return marker;
        },
        polyline: (coords, options) => {
            const line = { options, bindTooltip() { return this; }, addTo() { lines.push(this); return this; }, getBounds: () => coords };
            return line;
        },
    };
    let click;
    const manager = { map: { fitBounds() {} }, notify() {},
        config: { trek: { stops, stages: [{ id: 5, day: 1, mode: 'walk', source: 'straight_line', label: 'Cave visit', line: [[27.93, 84.40], [27.95, 84.42]], to_stop: 2 }] } },
        element: { closest: () => ({ querySelectorAll: () => [{ dataset: { trekStage: '5' }, addEventListener(_type, listener) { click = listener; } }] }) },
    };
    const renderer = initializeTrekMap(L, manager);
    assert.equal(markers.length, 2);
    assert.match(markers[0].options.icon.html, />1, 3</);
    assert.match(markers[0].popup, /3\. Bandipur/);
    assert.match(markers[1].label, /Siddha Cave/);
    assert.equal(markers[1].labelOptions.permanent, true);
    assert.equal(lines[0].options.dashArray, '6 8');
    click(); assert.equal(focused[0], markers[1]);
    renderer.destroy();
});
