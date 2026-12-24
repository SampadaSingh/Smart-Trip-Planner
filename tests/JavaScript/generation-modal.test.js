import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeGeneration, nextDelay } from '../../resources/js/generation-modal.js';

const STORE = '/app/trips/1/itinerary-runs';
const STATUS = '/app/trips/1/itinerary-runs/7';

const node = (extra = {}) => {
    const listeners = {};
    return {
        textContent: '', hidden: false, dataset: {}, ...extra,
        addEventListener: (name, callback) => { listeners[name] = callback; },
        fire: (name, event = {}) => listeners[name]?.(event),
    };
};

const payload = (values) => ({ id: 7, status: 'queued', step: 0, stalled: false, finished: false, current: true, url: null,
    message: null, status_url: STATUS, cancel_url: `${STATUS}/cancel`, ...values });

function page({ responses, resume = false }) {
    const parts = Object.fromEntries(['title', 'message', 'spinner', 'steps', 'retry', 'cancel', 'close', 'reload'].map((name) => [name, node()]));
    const steps = [node(), node(), node(), node()];
    const dialog = node({
        open: false, dataset: { storeUrl: STORE, revision: '3' },
        showModal() { this.open = true; },
        close() { this.open = false; this.fire('close'); },
        querySelector: (selector) => parts[selector.match(/data-generation-(\w+)/)[1]],
        querySelectorAll: () => steps,
    });
    const button = node({ textContent: 'Generate itinerary' });
    const form = { querySelector: (selector) => ({ value: { input_revision: '3', generation_head: '', idempotency_key: 'first-key' }[selector.match(/"(\w+)"/)[1]] }) };
    const show = resume ? node({ dataset: { statusUrl: STATUS } }) : null;
    const root = node({
        visibilityState: 'visible',
        querySelector: (selector) => ({ '[data-generation]': dialog, '[data-generation-show]': show, 'meta[name="csrf-token"]': { content: 'token' } })[selector] ?? null,
        querySelectorAll: () => (resume ? [] : [button]),
    });
    const visited = [];
    let reloads = 0;
    const win = node({ location: { assign: (url) => visited.push(url), reload: () => reloads++ } });
    const requests = [];
    const send = async (url, options) => {
        requests.push({ url, method: options.method ?? 'GET', body: options.body && JSON.parse(options.body) });
        const next = responses.shift();
        if (next instanceof Error) throw next;
        const [status, body] = Array.isArray(next) ? next : [200, next];
        return { ok: status < 400, status, json: async () => body };
    };
    initializeGeneration(root, win, send);
    const click = () => {
        let prevented = false;
        root.fire('submit', { target: { closest: () => form }, preventDefault: () => { prevented = true; } });
        return prevented;
    };
    return { parts, steps, dialog, button, show, requests, visited, click, reloads: () => reloads };
}

const settle = () => new Promise((resolve) => setImmediate(resolve));

// Node 20.10's mock timers lose entries after clearTimeout, so the tests keep their own queue.
let queue = new Map();

function fakeTimers(t) {
    queue = new Map();
    let id = 0;
    t.mock.method(globalThis, 'setTimeout', (callback) => { queue.set(++id, callback); return id; });
    t.mock.method(globalThis, 'clearTimeout', (timer) => { queue.delete(timer); });
}

async function tick() {
    const due = [...queue.values()];
    queue.clear();
    due.forEach((callback) => callback());
    await settle();
}

test('polling slows down but never past the limit', () => {
    assert.equal(nextDelay(1200), 1680);
    assert.equal(nextDelay(9000), 10_000);
});

test('generates over the current page, follows the job and opens the result', async (t) => {
    fakeTimers(t);
    const view = page({ responses: [[202, payload()], payload({ status: 'processing', step: 2 }),
        payload({ status: 'completed', finished: true, url: '/app/trips/1/itineraries/4' })] });

    assert.equal(view.click(), true, 'the form never navigates away');
    assert.equal(view.dialog.open, true);
    await settle();
    assert.deepEqual(view.requests[0], { url: STORE, method: 'POST', body: { input_revision: 3, generation_head: null, idempotency_key: 'first-key' } });
    await tick();
    assert.deepEqual(view.steps.map((step) => step.dataset.state), ['done', 'done', 'current', '']);
    await tick();
    assert.equal(view.parts.title.textContent, 'Your itinerary is ready');
    assert.deepEqual(view.visited, ['/app/trips/1/itineraries/4']);
});

test('repeated clicks send one request', async (t) => {
    fakeTimers(t);
    const view = page({ responses: [[202, payload()]] });
    view.click();
    view.click();
    await settle();
    view.parts.close.fire('click');
    view.click();

    assert.equal(view.requests.length, 1);
    assert.equal(view.dialog.open, true, 'clicking again only brings the window back');
});

test('a hidden window does not pull the traveller away', async (t) => {
    fakeTimers(t);
    const view = page({ responses: [[202, payload()], payload({ status: 'completed', finished: true, url: '/done' })] });
    view.click();
    await settle();
    view.parts.close.fire('click');
    await tick();

    assert.deepEqual(view.visited, []);
    assert.equal(view.button.textContent, 'View your itinerary');
    view.click();
    assert.deepEqual(view.visited, ['/done']);
});

test('a failure is explained and Retry makes a new request', async (t) => {
    fakeTimers(t);
    const view = page({ responses: [[202, payload()], payload({ status: 'failed', finished: true, message: 'The road service did not respond.' }),
        [202, payload({ id: 8 })]] });
    view.click();
    await settle();
    await tick();
    assert.equal(view.parts.message.textContent, 'The road service did not respond.');
    assert.equal(view.parts.retry.hidden, false);
    assert.equal(view.parts.spinner.hidden, true);

    view.parts.retry.fire('click');
    await settle();
    const [first, , second] = view.requests;
    assert.equal(second.method, 'POST');
    assert.equal(second.body.generation_head, 7);
    assert.notEqual(second.body.idempotency_key, first.body.idempotency_key);
});

test('retry after an unanswered request reuses the same key', async (t) => {
    fakeTimers(t);
    const view = page({ responses: [new Error('offline'), [202, payload()]] });
    view.click();
    await settle();
    assert.equal(view.parts.retry.hidden, false);
    view.parts.retry.fire('click');
    await settle();

    assert.equal(view.requests[1].body.idempotency_key, view.requests[0].body.idempotency_key);
});

test('a trip changed elsewhere asks for a reload instead of showing an old result', async (t) => {
    fakeTimers(t);
    const view = page({ responses: [[202, payload()], payload({ status: 'completed', finished: true, current: false, url: '/old' })] });
    view.click();
    await settle();
    await tick();

    assert.deepEqual(view.visited, []);
    assert.equal(view.parts.reload.hidden, false);
});

test('a refused request shows the server reason', async (t) => {
    const view = page({ responses: [[422, { errors: { generation: ['Choose a supported transport mode.'] } }]] });
    view.click();
    await settle();

    assert.equal(view.parts.message.textContent, 'Choose a supported transport mode.');
});

test('lost contact and very long waits end with Retry', async (t) => {
    fakeTimers(t);
    let now = 0;
    t.mock.method(Date, 'now', () => now);
    const lost = page({ responses: [[202, payload()], ...Array(5).fill(new Error('offline'))] });
    lost.click();
    await settle();
    for (let i = 0; i < 5; i++) await tick();
    assert.match(lost.parts.message.textContent, /lost contact/);
    assert.equal(lost.parts.retry.hidden, false);

    const slow = page({ responses: [[202, payload()], payload(), payload()] });
    slow.click();
    await settle();
    now = 61_000;
    await tick();
    assert.match(slow.parts.message.textContent, /longer than usual/);
    now = 11 * 60_000;
    await tick();
    assert.match(slow.parts.message.textContent, /much longer/);
    assert.equal(slow.parts.retry.hidden, false);
});

test('a page opened while planning picks the progress up without a new request', async (t) => {
    fakeTimers(t);
    const view = page({ resume: true, responses: [payload({ status: 'processing', step: 1 }), payload({ status: 'failed', finished: true })] });
    await settle();
    assert.equal(view.dialog.open, true);
    await tick();
    view.parts.close.fire('click');

    assert.ok(view.requests.every((request) => request.method === 'GET'));
    assert.equal(view.reloads(), 1);
});
