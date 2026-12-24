import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeFreshOnReturn } from '../../resources/js/fresh-on-return.js';

function restore({ persisted, marked = true, unsaved = false }) {
    let show;
    let reloads = 0;
    const page = { addEventListener: (name, callback) => { show = callback; }, location: { reload: () => { reloads += 1; } } };
    const root = { querySelector: (selector) => (selector === '[data-unsaved]' ? unsaved : marked) || null };
    initializeFreshOnReturn(page, root);
    show({ persisted });
    return reloads;
}

test('a trip page restored by back or forward is loaded again', () => {
    assert.equal(restore({ persisted: true }), 1);
});

test('first loads, other pages and unsaved edits are left alone', () => {
    assert.equal(restore({ persisted: false }), 0);
    assert.equal(restore({ persisted: true, marked: false }), 0);
    assert.equal(restore({ persisted: true, unsaved: true }), 0);
});
