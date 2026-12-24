import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeItinerarySync } from '../../resources/js/itinerary-sync.js';

test('submits the update once when the page asks for it', () => {
    const button = { hidden: false };
    let submitted = 0;
    const form = { querySelector: () => button, requestSubmit: () => submitted++ };
    assert.equal(initializeItinerarySync({ querySelector: (selector) => (selector.includes('[data-auto]') ? form : null) }), true);
    assert.equal(submitted, 1);
    assert.equal(button.hidden, true);
});

test('leaves a failed update for the traveller to retry', () => {
    assert.equal(initializeItinerarySync({ querySelector: () => null }), false);
});
