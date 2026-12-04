import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeTripEditors } from '../../resources/js/trip-editor.js';

test('changing a guided trip planning mode keeps alternatives without duplicate submitted IDs', () => {
    let changed;
    const planningMode = { value: '2', addEventListener(event, callback) { if (event === 'change') changed = callback; } };
    const primary = { value: '2' };
    const otherModes = [{ value: '1', disabled: false }, { value: '2', disabled: true }];
    const editor = {
        querySelector(selector) { return selector === '[data-edit-planning-mode]' ? planningMode : selector === '[data-edit-primary-value]' ? primary : null; },
        querySelectorAll(selector) { return selector === '[data-edit-other-mode]' ? otherModes : []; },
        addEventListener() {},
    };
    const original = globalThis.document;
    globalThis.document = { querySelectorAll() { return [editor]; } };
    try {
        initializeTripEditors();
        planningMode.value = '1';
        changed();
        assert.equal(primary.value, '1');
        assert.equal(otherModes[0].disabled, true);
        assert.equal(otherModes[1].disabled, false);
    } finally {
        globalThis.document = original;
    }
});
