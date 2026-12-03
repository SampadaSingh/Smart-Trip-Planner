import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeTripLocations } from '../../resources/js/trip-locations.js';

test('return route uses the start and switching to an open route restores the end field', () => {
    let onChange;
    const routeType = { value: 'return_to_start', addEventListener(event, callback) { if (event === 'change') onChange = callback; } };
    const endField = { hidden: false, disabled: false };
    const hint = { hidden: true };
    const fields = new Map([
        ['[name="route_type"]', routeType],
        ['[data-trip-location="end"]', endField],
        ['[data-return-end-hint]', hint],
    ]);
    const form = { querySelector(selector) { return fields.get(selector); } };
    const root = { querySelectorAll(selector) { return selector === 'form[data-trip-editor]' ? [form] : []; } };

    initializeTripLocations(root);
    assert.equal(endField.hidden, true);
    assert.equal(endField.disabled, true);
    assert.equal(hint.hidden, false);

    routeType.value = 'open';
    onChange();
    assert.equal(endField.hidden, false);
    assert.equal(endField.disabled, false);
    assert.equal(hint.hidden, true);
});
