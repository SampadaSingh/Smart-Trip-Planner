import { LatestRequest } from './location-search';

export function initializeImportStatus(root = document) {
    const streams = new Map();
    let timer;
    let stopped = false;
    async function refresh() {
        const pending = [...root.querySelectorAll('[data-import-run]')].filter((row) => ['queued', 'running', 'retrying'].includes(row.dataset.state));
        await Promise.all(pending.map(async (row) => {
            const stream = streams.get(row) || new LatestRequest(); streams.set(row, stream);
            try {
                const result = await stream.get(row.dataset.statusUrl); if (!result || stopped) return;
                row.dataset.state = result.status;
                row.querySelector('[data-import-state]').textContent = result.status;
                row.querySelector('[data-import-counts]').textContent = JSON.stringify(result.counters || {});
                row.querySelector('[data-import-error]').textContent = result.error || (['failed', 'partial'].includes(result.status) ? 'Reload this page to review and retry the run.' : '');
                row.querySelector('[data-import-heartbeat]').textContent = result.heartbeat_at || 'Not started';
            } catch (error) { row.querySelector('[data-import-error]').textContent = `Progress unavailable: ${error.message}`; }
        }));
        if (!stopped && pending.length) timer = setTimeout(refresh, 10000);
    }
    refresh();
    const stop = () => { stopped = true; clearTimeout(timer); streams.forEach((stream) => stream.destroy()); };
    window.addEventListener('pagehide', stop, { once: true });
    return stop;
}
