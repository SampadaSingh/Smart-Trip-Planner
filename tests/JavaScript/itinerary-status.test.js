import test from 'node:test';
import assert from 'node:assert/strict';
import { describeStatus, initializeItineraryStatus, nextDelay } from '../../resources/js/itinerary-status.js';

/** A panel, a manual clock and a scripted server. */
function page(answers) {
    const saved = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, setTimeout: globalThis.setTimeout, clearTimeout: globalThis.clearTimeout };
    const parts = Object.fromEntries(['label', 'stage', 'note', 'retry'].map(name => [`[data-itinerary-${name}]`, { textContent: '', hidden: true }]));
    const listeners = {};
    const state = { timers: [], calls: 0, reloads: 0, listeners };
    globalThis.document = { visibilityState: 'visible', addEventListener: (name, run) => { listeners[name] = run; }, removeEventListener: name => { delete listeners[name]; } };
    globalThis.window = { addEventListener: (name, run) => { listeners[name] = run; } };
    globalThis.setTimeout = (run, delay) => { state.timers.push({ run, delay }); return state.timers.length; };
    globalThis.clearTimeout = id => { if (state.timers[id - 1]) state.timers[id - 1].cancelled = true; };
    globalThis.fetch = async () => {
        const answer = answers[Math.min(state.calls++, answers.length - 1)];
        if (answer instanceof Error) throw answer;
        return { ok: true, status: 200, json: async () => answer };
    };
    state.part = name => parts[`[data-itinerary-${name}]`];
    state.tick = () => { const timer = state.timers.at(-1); assert.ok(!timer.cancelled, 'a check is scheduled'); return timer.run(); };
    state.restore = () => Object.assign(globalThis, saved);
    initializeItineraryStatus({ dataset: { itineraryProgress: '/run/1' }, querySelector: key => parts[key] }, () => { state.reloads++; });
    return state;
}

const waiting = { status: 'queued', stage: null, notice: null, stalled: false, finished: false };

test('delays grow to a limit', () => {
    let delay = 1200;
    for (let i = 0; i < 20; i++) delay = nextDelay(delay);
    assert.equal(delay, 10000);
});

test('texts come from the real state and never show a percentage', () => {
    assert.equal(describeStatus(waiting).label, 'Generation queued');
    assert.deepEqual(describeStatus({ ...waiting, status: 'processing', stage: 'Planning routes', notice: 'Still working' }),
        { label: 'Generating itinerary', stage: 'Planning routes', note: 'Still working' });
});

test('the page follows queued and processing, then opens the result once and stops', async () => {
    const view = page([waiting, waiting, { ...waiting, status: 'processing', stage: 'Scheduling' }, { status: 'completed', finished: true }]);
    try {
        await view.tick();
        const first = view.timers.at(-1).delay;
        await view.tick();
        assert.ok(view.timers.at(-1).delay > first, 'an unchanged state is checked less often');
        await view.tick();
        assert.equal(view.part('stage').textContent, 'Scheduling');
        assert.equal(view.timers.at(-1).delay, 1200, 'a new state is followed closely again');
        const scheduled = view.timers.length;
        await view.tick();
        assert.equal(view.reloads, 1);
        assert.equal(view.timers.length, scheduled, 'no check after a finished state');
        assert.equal(view.listeners.visibilitychange, undefined);
    } finally { view.restore(); }
});

test('a failed run also ends the checks', async () => {
    const view = page([{ status: 'failed', finished: true }]);
    try { await view.tick(); assert.equal(view.reloads, 1); assert.equal(view.calls, 1); } finally { view.restore(); }
});

test('a lost connection is explained and checked again', async () => {
    const view = page([new Error('offline'), waiting]);
    try {
        await view.tick();
        assert.match(view.part('note').textContent, /temporarily unavailable/);
        await view.tick();
        assert.equal(view.part('label').textContent, 'Generation queued');
        assert.equal(view.reloads, 0);
    } finally { view.restore(); }
});

test('a stalled run offers a retry and returning to the tab checks at once', async () => {
    const view = page([{ ...waiting, stalled: true, notice: 'Try again now' }, waiting]);
    try {
        await view.tick();
        assert.equal(view.part('retry').hidden, false);
        view.listeners.visibilitychange();
        await new Promise(resolve => setImmediate(resolve));
        assert.equal(view.calls, 2);
        assert.equal(view.part('retry').hidden, true);
    } finally { view.restore(); }
});
