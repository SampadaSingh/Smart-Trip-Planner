import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeMonthFilter, initializeRowDetails, initializeSectionTabs } from '../../resources/js/sections.js';

const element = (extra = {}) => ({ attributes: {}, hidden: false, dataset: {}, setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; }, addEventListener(name, callback) { this.onclick = callback; }, ...extra });

test('section tabs show one section, follow the address and keep links into a section working', () => {
    const sections = { '#places': element({ querySelector: () => null }), '#settings': element({ querySelector: hash => hash === '#hours' ? {} : null }) };
    const links = Object.keys(sections).map(hash => element({ hash }));
    const nav = element({ querySelectorAll: () => links });
    const root = { querySelector: selector => selector === '[data-section-tabs]' ? nav : sections[selector] };
    const listeners = {};
    const win = { location: { hash: '#hours' }, history: { state: null, replaceState(state, title, hash) { win.location.hash = hash; } }, addEventListener: (name, callback) => { listeners[name] = callback; } };
    initializeSectionTabs(root, win);
    assert.deepEqual([sections['#places'].hidden, sections['#settings'].hidden], [true, false], 'a link into a section opens it');
    nav.onclick({ target: { closest: () => links[0] }, preventDefault() {} });
    assert.deepEqual([sections['#places'].hidden, sections['#settings'].hidden], [false, true]);
    assert.equal(win.location.hash, '#places');
    assert.equal(links[0].attributes['aria-current'], 'true'); assert.equal(links[1].attributes['aria-current'], undefined);
    win.location.hash = ''; listeners.hashchange();
    assert.equal(sections['#places'].hidden, false, 'no address shows the first section');
});

test('a row opens its details, but links and edit buttons do not', () => {
    const details = { open: false };
    const head = { parentElement: { querySelector: () => details } };
    const root = element(); initializeRowDetails(root);
    const press = matches => root.onclick({ target: { closest: selector => selector === '[data-row-head]' ? head : selector === matches ? {} : null } });
    press(null); assert.equal(details.open, true);
    press('a, .itinerary-edit-actions'); assert.equal(details.open, true);
    press(null); assert.equal(details.open, false);
    press('[data-itinerary-select]'); press('[data-itinerary-select]'); assert.equal(details.open, true);
});

test('month buttons show one month or all of them', () => {
    const buttons = ['', 'May 2027', 'June 2027'].map(value => element({ value }));
    const months = ['May 2027', 'June 2027'].map(month => element({ dataset: { month } }));
    const filter = element({ hidden: true, querySelectorAll: () => buttons });
    initializeMonthFilter({ querySelector: () => filter, querySelectorAll: () => months });
    assert.equal(filter.hidden, false);
    const press = button => filter.onclick({ target: { closest: () => button } });
    press(buttons[2]); assert.deepEqual(months.map(month => month.hidden), [true, false]);
    assert.equal(buttons[2].attributes['aria-pressed'], 'true');
    press(buttons[0]); assert.deepEqual(months.map(month => month.hidden), [false, false]);
});
