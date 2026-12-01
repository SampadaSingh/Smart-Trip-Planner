import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initializeNavigation } from '../../resources/js/navigation.js';

// Small DOM doubles exercise our event wiring/state without a browser or a
// new dependency. Visual layout and native browser behavior need a browser run.
class Events {
    listeners = new Map();
    addEventListener(type, callback) {
        const callbacks = this.listeners.get(type) || [];
        callbacks.push(callback);
        this.listeners.set(type, callbacks);
    }
    emit(type, event = {}) {
        for (const callback of this.listeners.get(type) || []) callback({ target: this, ...event });
    }
}

class ElementDouble extends Events {
    dataset = {};
    attributes = new Map();
    hidden = false;
    parent = null;
    textContent = '';
    focused = false;
    constructor(tag = 'div') { super(); this.tag = tag; }
    getAttribute(key) { return this.attributes.get(key) ?? null; }
    setAttribute(key, value) { this.attributes.set(key, value); }
    contains(node) { return node === this || Boolean(node?.parent && this.contains(node.parent)); }
    closest(selector) {
        if (selector === 'a' && this.tag === 'a') return this;
        if (selector === '[data-menu-root]' && this.menuRoot) return this;
        return this.parent?.closest(selector) || null;
    }
    querySelector() { return this.label; }
    focus() { this.focused = true; }
}

function fixture(desktop = false) {
    const document = new Events();
    const media = new Events();
    media.matches = desktop;
    const menu = new ElementDouble();
    menu.menuRoot = true;
    const button = new ElementDouble('button');
    button.parent = menu;
    button.hidden = true;
    button.label = new ElementDouble('span');
    button.dataset.menuLabel = 'primary navigation';
    button.setAttribute('aria-controls', 'navigation');
    const panel = new ElementDouble();
    panel.parent = menu;
    const link = new ElementDouble('a');
    link.parent = panel;
    document.querySelectorAll = () => [button];
    document.getElementById = (id) => id === 'navigation' ? panel : null;
    globalThis.document = document;
    globalThis.window = { matchMedia: (query) => { assert.equal(query, '(min-width: 64rem)'); return media; } };
    globalThis.Element = ElementDouble;
    globalThis.Node = ElementDouble;
    initializeNavigation(document);
    return { document, media, menu, button, panel, link };
}

test('mobile navigation opens, exposes correct ARIA state, and closes on Escape with focus restored', () => {
    const { button, panel, menu } = fixture();
    assert.equal(button.hidden, false);
    assert.equal(panel.hidden, true);
    assert.equal(button.getAttribute('aria-expanded'), 'false');
    button.emit('click');
    assert.equal(panel.hidden, false);
    assert.equal(button.getAttribute('aria-expanded'), 'true');
    assert.equal(button.getAttribute('aria-label'), 'Close primary navigation');
    assert.equal(button.label.textContent, 'Close');
    menu.emit('keydown', { key: 'Escape' });
    assert.equal(panel.hidden, true);
    assert.equal(button.focused, true);
    assert.equal(button.label.textContent, 'Menu');
});

test('outside clicks and selected navigation links close the mobile panel', () => {
    const { button, panel, document, link } = fixture();
    button.emit('click');
    document.emit('click', { target: new ElementDouble() });
    assert.equal(panel.hidden, true);
    button.emit('click');
    panel.emit('click', { target: link });
    assert.equal(panel.hidden, true);
});

test('desktop navigation is visible without a toggle and breakpoint changes reset the mobile state', () => {
    const { media, button, panel, document, link } = fixture(true);
    assert.equal(button.hidden, true);
    assert.equal(panel.hidden, false);
    document.activeElement = link;
    media.matches = false;
    media.emit('change');
    assert.equal(button.hidden, false);
    assert.equal(panel.hidden, true);
    assert.equal(button.focused, true);
    button.emit('click');
    media.matches = true;
    media.emit('change');
    assert.equal(button.hidden, true);
    assert.equal(panel.hidden, false);
});

test('reinitialization does not bind duplicate toggle handlers', () => {
    const { document, button, panel } = fixture();
    initializeNavigation(document);
    button.emit('click');
    assert.equal(panel.hidden, false);
    assert.equal(button.listeners.get('click').length, 1);
});

test('an unmatched menu target is ignored safely', () => {
    const { document, button } = fixture();
    delete button.dataset.menuReady;
    document.getElementById = () => null;
    assert.doesNotThrow(() => initializeNavigation(document));
});
