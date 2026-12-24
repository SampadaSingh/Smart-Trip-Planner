import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeItineraryEditor } from '../../resources/js/maps/itinerary-editor.js';

const input = (value, dataset = {}) => ({ value, defaultValue: value, dataset });

/** Two days: one visit on a fixed time, one free visit, and a travel day without visits. */
function page(respond) {
    const card = (id, start, arrival, end) => {
        const fields = { '[data-visit-start]': input(start), '[data-visit-end]': input(end, { arrival }) };
        return { dataset: { visitId: id }, fields, querySelector: selector => fields[selector] ?? null };
    };
    const cards = [card('place-1', '10:00', '10:00', '11:00'), card('place-2', '', '11:30', '12:30')];
    const list = (date, visits, hidden, start) => {
        const day = { hidden, querySelector: () => input(start) };
        return { dataset: { editList: date }, querySelectorAll: () => visits, closest: () => day };
    };
    const lists = [list('2026-12-05', [], true, '06:00'), list('2026-12-06', cards, false, '08:00')];
    const status = { textContent: '' };
    const handlers = {};
    const root = { dataset: { editUrl: '/edit', editRevision: '3', editHead: '7' }, addEventListener: (name, handler) => { handlers[name] = handler; },
        querySelector: () => status, querySelectorAll: selector => selector === '[data-edit-list]' ? lists : [] };
    const sent = [], visited = [];
    globalThis.document = { querySelector: () => ({ content: 'token' }) };
    globalThis.window = { addEventListener() {}, location: { assign: url => visited.push(url) } };
    globalThis.fetch = async (url, options) => { sent.push(JSON.parse(options.body)); return respond ? respond() : { ok: true, status: 200, json: async () => ({ url: '/itineraries/9' }) }; };
    initializeItineraryEditor(root);
    const press = async (attribute, dataset = {}) => {
        const button = { dataset, hasAttribute: name => name === attribute };
        handlers.click({ target: { closest: () => button } });
        await new Promise(resolve => setTimeout(resolve));
    };
    return { cards, handlers, press, root, sent, status, visited };
}

async function withPage(respond, run) {
    const original = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch };
    try { await run(page(respond)); } finally { Object.assign(globalThis, original); }
}

test('saving keeps fixed times, sends every day in order and returns to the edited day', () => withPage(null, async ({ press, sent, visited }) => {
    await press('data-save-itinerary');
    assert.deepEqual(sent[0], { input_revision: 3, generation_head: 7, orders: { '2026-12-05': [], '2026-12-06': ['place-1', 'place-2'] }, removed: [],
        locks: { 'place-1': '10:00', 'place-2': null }, durations: {}, day_starts: { '2026-12-05': '06:00', '2026-12-06': '08:00' } });
    assert.deepEqual(visited, ['/itineraries/9?date=2026-12-06']);
}));

test('a changed end becomes a visit length and a cleared start frees the visit', () => withPage(null, async ({ cards, press, sent }) => {
    cards[0].fields['[data-visit-start]'].value = '';
    cards[1].fields['[data-visit-end]'].value = '13:15';
    await press(null, { optimizeDay: '2026-12-06' });
    assert.deepEqual([sent[0].locks['place-1'], sent[0].durations, sent[0].optimize_date], [null, { 'place-2': 105 }, '2026-12-06']);
}));

test('an end before the start is refused before anything is sent', () => withPage(null, async ({ cards, press, sent, status }) => {
    cards[0].fields['[data-visit-end]'].value = '09:30';
    await press('data-save-itinerary');
    assert.equal(sent.length, 0);
    assert.match(status.textContent, /after its start/);
}));

test('a refused edit keeps the page, its unsaved mark and the server reason', () => withPage(
    () => ({ ok: false, status: 422, json: async () => ({ errors: { edits: ['Current travel calculation is unavailable. No proposal was saved.'] } }) }),
    async ({ handlers, press, root, status, visited }) => {
        handlers.change({ target: { matches: () => true } });
        await press('data-save-itinerary');
        assert.deepEqual(visited, []);
        assert.equal(root.dataset.unsaved, 'true');
        assert.match(status.textContent, /unavailable/);
    }));
