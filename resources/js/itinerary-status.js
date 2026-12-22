import { LatestRequest } from './maps/location-search';

export function initializeItineraryStatus(panel) {
    const label = panel.querySelector('[data-itinerary-label]');
    const note = panel.querySelector('[data-itinerary-note]');
    const request = new LatestRequest();
    let timer;
    let stopped = false;

    async function refresh() {
        try {
            const result = await request.get(panel.dataset.itineraryProgress);
            if (stopped || !result) return;
            if (result.status !== 'queued' && result.status !== 'running') {
                window.location.reload();
                return;
            }
            label.textContent = result.status === 'queued' ? 'Generation queued' : 'Generating itinerary';
            note.textContent = result.notice || (result.status === 'queued'
                ? 'Waiting for the planner to start.'
                : 'Checking travel times, opening hours, and costs.');
            const retry = panel.querySelector('[data-itinerary-retry]');
            if (retry) retry.hidden = !result.stalled;
        } catch {
            if (!stopped) note.textContent = 'Progress is temporarily unavailable. You can refresh this page.';
        }
        if (!stopped) timer = setTimeout(refresh, 2500);
    }

    timer = setTimeout(refresh, 1200);
    window.addEventListener('pagehide', () => {
        stopped = true;
        clearTimeout(timer);
        request.destroy();
    }, { once: true });
}
