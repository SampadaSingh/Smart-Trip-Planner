const FIRST = 1200;
const LONGEST = 10000;
const SLOW = 60_000;
const LIMIT = 10 * 60_000;
const LOST_AFTER = 5;

/** Quick checks at first, then slower ones. A change of step starts over. */
export function nextDelay(current) {
    return Math.min(LONGEST, Math.round(current * 1.4));
}

// crypto.randomUUID exists only on secure pages; a plain http host still needs a key.
function newKey() {
    if (globalThis.crypto.randomUUID) return globalThis.crypto.randomUUID();
    return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (digit) =>
        (Number(digit) ^ (globalThis.crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (Number(digit) / 4)))).toString(16));
}

/**
 * Generation progress over the current page. The queued job and its status address do the work; this only starts
 * it, follows it and opens the result.
 */
export function initializeGeneration(root = document, win = window, send = (...args) => win.fetch(...args)) {
    const dialog = root.querySelector('[data-generation]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const part = (name) => dialog.querySelector(`[data-generation-${name}]`);
    const title = part('title');
    const message = part('message');
    const spinner = part('spinner');
    const stepList = part('steps');
    const steps = [...dialog.querySelectorAll('[data-generation-step]')];
    const retry = part('retry');
    const cancel = part('cancel');
    const close = part('close');
    const reload = part('reload');
    const show = root.querySelector('[data-generation-show]');
    const buttons = [...root.querySelectorAll('form[data-generate] button[type="submit"]')];
    const labels = buttons.map((button) => button.textContent);

    let busy = false;
    let run = null;
    let ready = '';
    let again = () => {};
    let timer;
    let delay = FIRST;
    let step = -1;
    let failures = 0;
    let since = 0;

    const open = () => { if (!dialog.open) dialog.showModal(); };
    const label = (text) => buttons.forEach((button, index) => { button.textContent = text ?? labels[index]; });

    function view(heading, text, actions = {}) {
        title.textContent = heading;
        if (message.textContent !== text) message.textContent = text;
        retry.hidden = !actions.retry;
        cancel.hidden = !actions.cancel;
        reload.hidden = !actions.reload;
        close.textContent = actions.working ? 'Hide' : 'Close';
        spinner.hidden = !actions.working;
        stepList.hidden = !actions.working;
    }

    function working(current, text = 'You can hide this window; planning carries on.', actions = {}) {
        steps.forEach((item, index) => { item.dataset.state = index < current ? 'done' : index === current ? 'current' : ''; });
        view('Creating your itinerary', text, { working: true, cancel: Boolean(run), ...actions });
    }

    function fail(text, { retryWith = null, mustReload = false } = {}) {
        clearTimeout(timer);
        busy = false;
        again = retryWith ?? again;
        label(null);
        view('Your itinerary is not ready', text, { retry: Boolean(retryWith), reload: mustReload });
        open();
    }

    function refused(response, body) {
        const stale = [401, 403, 404, 409, 419].includes(response.status);
        const text = response.status === 419 || response.status === 401 ? 'Your session ended. Reload the page and sign in again.'
            : response.status === 429 ? 'Too many tries in a short time. Wait a minute, then retry.'
                : Object.values(body.errors ?? {}).flat()[0]
                    ?? (response.status < 500 && body.message) ?? 'Something went wrong on our side. Your trip is saved.';
        fail(text, stale ? { mustReload: true } : { retryWith: again });
    }

    async function call(url, options = {}) {
        const response = await send(url, {
            credentials: 'same-origin',
            signal: AbortSignal.timeout(30_000),
            ...options,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': root.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
        });
        return [response, await response.json().catch(() => ({}))];
    }

    async function start(body) {
        busy = true;
        run = null;
        ready = '';
        step = -1;
        since = Date.now();
        failures = 0;
        // Sending the same key again is safe: the server answers with the request it already has.
        again = () => start(body);
        label('Show progress');
        working(0);
        open();
        try {
            const [response, data] = await call(dialog.dataset.storeUrl, { method: 'POST', body: JSON.stringify(body) });
            if (!response.ok) return refused(response, data);
            follow(data);
        } catch {
            fail('We could not reach the server. Check your connection and retry.', { retryWith: again });
        }
    }

    function fresh() {
        return start({ input_revision: Number(dialog.dataset.revision), generation_head: run?.id ?? null, idempotency_key: newKey() });
    }

    function follow(data) {
        run = data;
        failures = 0;
        if (data.finished) return finish(data);
        const waited = Date.now() - since;
        const resume = () => { since = Date.now(); busy = true; working(data.step); poll(data.status_url); };
        if (waited >= LIMIT) return fail('This is taking much longer than expected. Your trip is saved.', { retryWith: resume });
        if (data.stalled) {
            again = () => start({ input_revision: Number(dialog.dataset.revision), generation_head: data.id, idempotency_key: newKey() });
            working(data.step, 'The planner has not responded for a while. Your trip is saved.', { retry: true });
        } else {
            working(data.step, waited >= SLOW ? 'This is taking longer than usual. You can hide this window and come back.' : undefined);
        }
        delay = data.step === step ? nextDelay(delay) : FIRST;
        step = data.step;
        timer = setTimeout(() => poll(data.status_url), delay);
    }

    async function poll(url) {
        clearTimeout(timer);
        try {
            const [response, data] = await call(url);
            if (!busy) return;
            if ([401, 403, 404, 419].includes(response.status)) return refused(response, data);
            if (!response.ok) throw new Error('status unavailable');
            follow(data);
        } catch {
            if (!busy) return;
            failures += 1;
            if (failures >= LOST_AFTER) {
                return fail('We lost contact with the server. Planning may still be running.', {
                    retryWith: () => { busy = true; failures = 0; working(Math.max(step, 0)); poll(url); },
                });
            }
            message.textContent = 'Progress is temporarily unavailable. Checking again shortly.';
            delay = nextDelay(delay);
            timer = setTimeout(() => poll(url), delay);
        }
    }

    function finish(data) {
        clearTimeout(timer);
        if (data.status === 'completed' && data.url && data.current) {
            busy = false;
            ready = data.url;
            label('View your itinerary');
            if (show) show.textContent = 'View your itinerary';
            view('Your itinerary is ready', 'Opening it now…');
            // Someone who hid the window is busy with the page, so they choose when to leave it.
            if (dialog.open) win.location.assign(data.url);
            return;
        }
        if (!data.current) return fail('Your trip changed while we were planning. Reload the page and generate again.', { mustReload: true });
        fail(data.message ?? 'We could not finish your itinerary. Your trip is saved.', { retryWith: fresh });
    }

    root.addEventListener('submit', (event) => {
        const form = event.target.closest?.('form[data-generate]');
        if (!form) return;
        event.preventDefault();
        if (ready) return win.location.assign(ready);
        if (busy) return open();
        const value = (name) => form.querySelector(`[name="${name}"]`)?.value;
        start({
            input_revision: Number(value('input_revision')),
            // After an attempt on this page, the newest request is the one just seen, not the one in the form.
            generation_head: run?.id ?? (Number(value('generation_head')) || null),
            idempotency_key: run ? newKey() : value('idempotency_key'),
        });
    });

    function resumeFrom(url) {
        busy = true;
        since = Date.now();
        again = () => poll(url);
        working(0);
        open();
        poll(url);
    }

    show?.addEventListener('click', () => {
        if (ready) return win.location.assign(ready);
        if (busy || run) return open();
        resumeFrom(show.dataset.statusUrl);
    });
    retry.addEventListener('click', () => again());
    reload.addEventListener('click', () => win.location.reload());
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        // A page opened while planning has no Generate button, so it has to be read again after a failure.
        if (!busy && !ready && !buttons.length) win.location.reload();
    });
    cancel.addEventListener('click', async () => {
        const url = run?.cancel_url;
        if (!url) return;
        busy = false;
        clearTimeout(timer);
        try {
            const [response, data] = await call(url, { method: 'POST' });
            if (!response.ok) return refused(response, data);
            finish(data);
        } catch {
            fail('We could not cancel the request. Reload the page to see where it stands.', { mustReload: true });
        }
    });
    root.addEventListener('visibilitychange', () => {
        if (busy && run && !run.finished && root.visibilityState === 'visible') {
            delay = FIRST;
            poll(run.status_url);
        }
    });
    win.addEventListener('pagehide', () => { busy = false; clearTimeout(timer); });

    // Coming back to a trip that is still being planned picks the progress up again.
    if (show) resumeFrom(show.dataset.statusUrl);
}
