import { LatestRequest, queryUrl, textElement } from './maps/location-search.js';

export function initializeTripLocations(root = document) {
    root.querySelectorAll('form[data-trip-editor]').forEach(form => {
        const routeType = form.querySelector('[name="route_type"]');
        const endField = form.querySelector('[data-trip-location="end"]');
        const returnHint = form.querySelector('[data-return-end-hint]');
        if (!routeType || !endField || !returnHint) return;
        const updateEndField = () => {
            const returning = routeType.value === 'return_to_start';
            endField.hidden = returning;
            endField.disabled = returning;
            returnHint.hidden = !returning;
        };
        routeType.addEventListener('change', updateEndField);
        updateEndField();
    });
    root.querySelectorAll('[data-trip-location]').forEach(field => {
        if (field.dataset.initialized) return;
        field.dataset.initialized = 'true';
        const stream = new LatestRequest();
        const input = field.querySelector('[data-location-label]');
        const latitude = field.querySelector('[data-location-latitude]');
        const longitude = field.querySelector('[data-location-longitude]');
        const results = field.querySelector('[data-location-suggestions]');
        const status = field.querySelector('[data-location-status]');
        let pendingConfirmation = false;
        input.addEventListener('input', () => {
            stream.destroy(); latitude.value = ''; longitude.value = ''; results.replaceChildren();
            pendingConfirmation = false;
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
                    const suffix = place.nepal_bounds && !place.nepal_bounds.in_nepal
                        ? ' (Outside Nepal — confirm)'
                        : (place.requires_confirmation ? ' (Confirm match)' : '');
                    const button = textElement('button', `${place.name}${suffix}`, 'text-link'); button.type = 'button';
                    button.addEventListener('click', () => {
                        if (place.requires_confirmation && !pendingConfirmation) {
                            pendingConfirmation = true;
                            status.textContent = `Ambiguous or boundary location (${(place.confirmation_reasons || []).join(', ')}). Click again to confirm: ${place.name}`;
                            return;
                        }
                        pendingConfirmation = false;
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
            if (field.disabled) return;
            if (input.value.trim() && (!latitude.value || !longitude.value)) {
                event.preventDefault(); status.textContent = 'Select a search result before saving this named location.'; input.focus();
            }
        });
        window.addEventListener('pagehide', () => stream.destroy(), { once: true });
    });
}
