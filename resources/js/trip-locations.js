import { LatestRequest, queryUrl, textElement } from './maps/location-search.js';

export function initializeTripLocations(root = document) {
    root.querySelectorAll('[data-trip-location]').forEach(field => {
        if (field.dataset.initialized) return;
        field.dataset.initialized = 'true';
        const stream = new LatestRequest();
        const input = field.querySelector('[data-location-label]');
        const latitude = field.querySelector('[data-location-latitude]');
        const longitude = field.querySelector('[data-location-longitude]');
        const results = field.querySelector('[data-location-suggestions]');
        const status = field.querySelector('[data-location-status]');
        input.addEventListener('input', () => {
            stream.destroy(); latitude.value = ''; longitude.value = ''; results.replaceChildren();
            status.textContent = input.value ? 'Search and select a location to resolve this address.' : 'No location selected.';
        });
        field.querySelector('[data-location-find]').addEventListener('click', async () => {
            if (input.value.trim().length < 3) { status.textContent = 'Enter at least three characters.'; return; }
            status.textContent = 'Searching locations…';
            try {
                const response = await stream.get(queryUrl(field.dataset.geocodeUrl, { q: input.value.slice(0, 120) }));
                if (!response) return;
                results.replaceChildren();
                for (const place of response.data) {
                    if (!Number.isFinite(place.latitude) || !Number.isFinite(place.longitude) || Math.abs(place.latitude) > 90 || Math.abs(place.longitude) > 180) continue;
                    const item = textElement('li', '');
                    const button = textElement('button', place.name, 'text-link'); button.type = 'button';
                    button.addEventListener('click', () => {
                        input.value = place.name.slice(0, 180);
                        latitude.value = place.latitude.toFixed(7); longitude.value = place.longitude.toFixed(7);
                        results.replaceChildren(); status.textContent = `Selected: ${place.name}`;
                    });
                    item.append(button); results.append(item);
                }
                status.textContent = results.children.length ? 'Choose the matching location below.' : 'No matching location. Try a more specific address.';
            } catch (error) { status.textContent = error.message; }
        });
        field.closest('form').addEventListener('submit', event => {
            if (input.value.trim() && (!latitude.value || !longitude.value)) {
                event.preventDefault(); status.textContent = 'Select a search result before saving this named location.'; input.focus();
            }
        });
        window.addEventListener('pagehide', () => stream.destroy(), { once: true });
    });
}
