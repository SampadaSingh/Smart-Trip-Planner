import test from 'node:test';
import assert from 'node:assert/strict';
import { placeKey, displayPlace, routePoint } from '../../resources/js/maps/place-record.js';
import { markerPlacesWithSelection } from '../../resources/js/maps/discovery.js';

test('source and attraction with the same numeric ID remain distinct selections and route stops', () => {
    const source = { id: 12, record_type: 'source_place', name: 'Original', label: 'English name', latitude: 28.2, longitude: 84 };
    const attraction = { ...source, record_type: 'attraction', name: 'Curated', label: undefined };
    assert.equal(placeKey(source), 'source_place:12');
    assert.equal(placeKey(attraction), 'attraction:12');
    assert.deepEqual(markerPlacesWithSelection([attraction], source, 2), [attraction, source]);
    assert.deepEqual(markerPlacesWithSelection([attraction], source, 1), [source]);
    assert.equal(routePoint(source).id, 'source_place:12');
    assert.equal(routePoint(source).record_type, 'source_place');
    assert.equal(routePoint(attraction).id, 'attraction:12');
    assert.equal(routePoint(source).name, 'English name');
    assert.equal(routePoint({ ...source, record_type: undefined }).id, 'location:12');
});

test('source display prefers the English label while keeping original multilingual values and source detail URL', () => {
    const row = { id: 4, record_type: 'source_place', name: 'Original', names: { ne: 'Original', en: 'Museum' }, label: 'Museum', category: { slug: 'museums', name: 'Museums' }, city: 'Pokhara', url: '/source-places/4' };
    const display = displayPlace(row);
    assert.equal(display.name, 'Museum');
    assert.equal(display.category, 'Museums');
    assert.equal(display.category_slug, 'museums');
    assert.equal(display.destination, 'Pokhara');
    assert.equal(display.url, '/source-places/4');
    assert.equal(row.name, 'Original');
    assert.deepEqual(display.names, row.names);
    assert.equal(displayPlace({ id: 4, name: 'Curated', category: 'Parks' }).name, 'Curated');
});
