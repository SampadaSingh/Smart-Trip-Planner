// Each stream owns its abort signal and sequence; late responses never replace newer results.
export class LatestRequest {
    constructor(fetcher = (...args) => fetch(...args)) { this.fetcher = fetcher; this.sequence = 0; this.controller = null; }
    async get(url, options = {}) {
        this.controller?.abort();
        const sequence = ++this.sequence;
        const controller = new AbortController();
        this.controller = controller;
        try {
            const response = await this.fetcher(url, { credentials: 'same-origin', ...options, signal: controller.signal, headers: { Accept: 'application/json', ...options.headers } });
            const data = await response.json().catch(() => ({}));
            if (sequence !== this.sequence) return null;
            if (!response.ok) throw new Error(data.message || (response.status === 429 ? 'Too many requests. Wait a moment and try again.' : 'This request could not be completed. Please try again.'));
            return data;
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== this.sequence) return null;
            throw error;
        }
    }
    destroy() { ++this.sequence; this.controller?.abort(); }
}

export function queryUrl(base, values) {
    const url = new URL(base, window.location.origin);
    Object.entries(values).forEach(([key, value]) => { if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, value); });
    return url;
}

export function textElement(tag, text, className = '') {
    const element = document.createElement(tag);
    element.textContent = text;
    if (className) element.className = className;
    return element;
}
