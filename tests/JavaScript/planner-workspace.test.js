import test from 'node:test';
import assert from 'node:assert/strict';
import { initializePlannerWorkspace } from '../../resources/js/planner-workspace.js';

test('the map switches panels on phones while wider screens retain the visible map beside Explore', () => {
    const previousWindow = globalThis.window;
    const previousEvent = globalThis.CustomEvent;
    const viewport = { matches: false };
    globalThis.window = { matchMedia() { return viewport; } };
    globalThis.CustomEvent = class { constructor(type) { this.type = type; } };
    const buttons = ['explore', 'route', 'map'].map(view => ({
        dataset: { plannerView: view },
        addEventListener(type, listener) { if (type === 'click') this.click = listener; },
        setAttribute(name, value) { if (name === 'aria-pressed') this.pressed = value; },
    }));
    const listeners = {};
    const root = {
        dataset: { view: 'explore' },
        querySelectorAll(selector) { return selector === '[data-planner-view]' ? buttons : []; },
        addEventListener(type, listener) { listeners[type] = listener; },
        dispatchEvent(event) { listeners[event.type]?.(); },
    };
    try {
        initializePlannerWorkspace(root);
        buttons[1].click();
        assert.equal(root.dataset.view, 'route');
        buttons[2].click();
        assert.equal(root.dataset.view, 'map');
        buttons[1].click();
        listeners['planner:show-map']();
        assert.equal(root.dataset.view, 'route');
        viewport.matches = true;
        buttons[2].click();
        assert.equal(root.dataset.view, 'map');
        buttons[1].click();
        assert.equal(root.dataset.view, 'route');
        listeners['planner:show-map']();
        assert.equal(root.dataset.view, 'map');
        assert.equal(buttons[2].pressed, 'true');
        viewport.matches = false;
        buttons[0].click();
        assert.equal(root.dataset.view, 'explore');
        assert.equal(buttons[0].pressed, 'true');
    } finally {
        globalThis.window = previousWindow;
        globalThis.CustomEvent = previousEvent;
    }
});
