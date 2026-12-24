import { LatestRequest } from './maps/location-search.js';

const FIRST = 1200;
const LONGEST = 10000;

/** Quick checks at first, then slower ones. A change of state starts over. */
export function nextDelay(current) {
    return Math.min(LONGEST, Math.round(current * 1.4));
}

export function describeStatus(result) {
    return result.status === 'queued'
        ? { label: 'Generation queued', stage: '', note: result.notice || 'Waiting for the planner to start.' }
        : { label: 'Generating itinerary', stage: result.stage || '', note: result.notice || 'The planner is working on your trip.' };
}

export function initializeItineraryStatus(panel, reload = () => window.location.reload()) {
    const label = panel.querySelector('[data-itinerary-label]');
    const stage = panel.querySelector('[data-itinerary-stage]');
    const note = panel.querySelector('[data-itinerary-note]');
    const retry = panel.querySelector('[data-itinerary-retry]');
    const request = new LatestRequest();
    let timer;
    let delay = FIRST;
    let state = '';
    let stopped = false;

    function stop() {
        stopped = true;
        clearTimeout(timer);
        request.destroy();
        document.removeEventListener('visibilitychange', onVisible);
    }

    async function refresh() {
        clearTimeout(timer);
        try {
            const result = await request.get(panel.dataset.itineraryProgress);
            if (stopped || !result) return;
            if (result.finished) {
                stop();
                // The same address shows the finished itinerary, or the reason and a way to try again.
                reload();
                return;
            }
            const text = describeStatus(result);
            if (label.textContent !== text.label) label.textContent = text.label;
            if (stage) {
                stage.textContent = text.stage;
                stage.hidden = !text.stage;
            }
            note.textContent = text.note;
            if (retry) retry.hidden = !result.stalled;
            const current = `${result.status}:${result.stage}`;
            delay = current === state ? nextDelay(delay) : FIRST;
            state = current;
        } catch {
            if (stopped) return;
            note.textContent = 'Progress is temporarily unavailable. Checking again shortly.';
            delay = nextDelay(delay);
        }
        if (!stopped) timer = setTimeout(refresh, delay);
    }

    function onVisible() {
        if (!stopped && document.visibilityState === 'visible') {
            delay = FIRST;
            refresh();
        }
    }

    timer = setTimeout(refresh, delay);
    document.addEventListener('visibilitychange', onVisible);
    window.addEventListener('pagehide', stop, { once: true });
}
