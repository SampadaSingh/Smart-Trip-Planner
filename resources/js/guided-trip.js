export function initializeGuidedTrip(root = document) {
    const form = root.querySelector('[data-guided-form]');
    if (!form) return;
    const steps = [...form.querySelectorAll('[data-trip-step]')];
    const links = [...form.querySelectorAll('[data-step-link]')];
    const back = form.querySelector('[data-trip-back]');
    const next = form.querySelector('[data-trip-next]');
    const submit = form.querySelector('[data-trip-submit]');
    const destinationList = form.querySelector('[data-destination-search]');
    const destinationIds = () => [...destinationList.querySelectorAll('[data-picker-value]')];
    const dates = [form.querySelector('[name="start_date"]'), form.querySelector('[name="end_date"]')];
    const restEnabled = form.querySelector('[data-rest-enabled]');
    const restSection = form.querySelector('[data-rest-section]');
    const restDates = form.querySelector('[data-rest-dates]');
    const initialRest = new Set(JSON.parse(restDates.dataset.initialRest || '[]'));
    let current = 0;

    const selectedRest = () => new Set([...restDates.querySelectorAll('input:checked')].map(input => input.value));
    const selectedModes = () => [...form.querySelectorAll('[name="transport_mode_ids[]"]:checked')];
    const show = index => {
        current = index;
        steps.forEach((step, i) => { step.hidden = i !== index; });
        links.forEach((link, i) => {
            link.setAttribute('aria-current', i === index ? 'step' : 'false');
        });
        back.hidden = index === 0;
        next.hidden = index === steps.length - 1;
        submit.hidden = index !== steps.length - 1;
    };
    // A field inside closed options must be visible before the browser can point at it.
    const reveal = field => { const options = field.closest?.('details'); if (options) options.open = true; };
    const invalid = (field, message) => {
        reveal(field);
        field.setCustomValidity(message);
        field.reportValidity();
        field.addEventListener('input', () => field.setCustomValidity(''), { once: true });
        field.addEventListener('change', () => field.setCustomValidity(''), { once: true });
        return false;
    };
    const validate = index => {
        const step = steps[index];
        for (const field of step.querySelectorAll('input:not([type="hidden"]), select')) {
            if (field.disabled || field.closest('[hidden]')) continue;
            if (!field.checkValidity()) { reveal(field); field.reportValidity(); return false; }
        }
        if (index === 0) {
            if (!destinationIds().length) return invalid(form.querySelector('[name="title"]'), 'Add at least one destination.');
            const unpicked = destinationIds().find(input => !input.value);
            if (unpicked) return invalid(unpicked.parentElement.querySelector('[data-picker-text]'), 'Choose a destination from the suggestions.');
            for (const prefix of ['start', 'end']) {
                const location = form.querySelector(`[data-trip-location="${prefix}"]`);
                if (location.disabled || (prefix === 'end' && !location.querySelector('[data-location-label]').value.trim())) continue;
                if (!location.querySelector('[data-location-latitude]').value) return invalid(location.querySelector('[data-location-label]'), 'Search and select a location result.');
            }
        }
        if (index === 1) {
            if (dates[0].value && dates[1].value && dates[1].value < dates[0].value) return invalid(dates[1], 'Return date must be on or after departure.');
            if (form.querySelector('[name="daily_end_time"]').value <= form.querySelector('[name="daily_start_time"]').value) return invalid(form.querySelector('[name="daily_end_time"]'), 'End time must be after start time.');
        }
        if (index === 2) {
            const interest = form.querySelector('[name="interest_tag_ids[]"]');
            if (interest && !form.querySelector('[name="interest_tag_ids[]"]:checked')) return invalid(interest, 'Choose at least one interest.');
            const modes = selectedModes();
            if (!modes.length) return invalid(form.querySelector('[name="transport_mode_ids[]"]'), 'Choose at least one transport mode.');
            if (!form.querySelector('[name="primary_transport_mode_id"]:checked')) return invalid(modes[0], 'Choose a mode to plan with.');
            if (restEnabled.checked && !selectedRest().size) return invalid(restEnabled, 'Choose a rest date or turn rest days off.');
            if (restEnabled.checked && selectedRest().size >= restDates.querySelectorAll('input').length) return invalid(restEnabled, 'Keep at least one sightseeing day.');
        }
        return true;
    };
    const updateDestination = () => {
        const names = destinationIds().filter(input => input.value).map(input => input.parentElement.querySelector('[data-picker-text]').value);
        form.querySelector('[data-summary-destination]').textContent = names.join(' → ') || 'Choose a destination';
    };
    const updateDates = () => {
        const start = dates[0].value ? new Date(`${dates[0].value}T12:00:00`) : null;
        const end = dates[1].value ? new Date(`${dates[1].value}T12:00:00`) : null;
        const maxDays = Number(form.dataset.maxDays) || 30;
        dates[1].min = dates[0].value;
        if (start && !Number.isNaN(start.valueOf())) {
            const max = new Date(start); max.setDate(max.getDate() + maxDays - 1);
            dates[1].max = `${max.getFullYear()}-${String(max.getMonth() + 1).padStart(2, '0')}-${String(max.getDate()).padStart(2, '0')}`;
        }
        const valid = start && end && !Number.isNaN(start.valueOf()) && !Number.isNaN(end.valueOf()) && end >= start;
        const count = valid ? Math.round((end - start) / 86400000) + 1 : 0;
        form.querySelector('[data-trip-duration]').textContent = count ? `${count} calendar day${count === 1 ? '' : 's'} · ${dates[0].value} to ${dates[1].value}` : 'Select dates to see your trip length.';
        form.querySelector('[data-summary-days]').textContent = count ? String(count) : '—';
        const prior = selectedRest();
        restDates.replaceChildren();
        if (count > 0 && count <= maxDays) for (let i = 0; i < count; i++) {
            const day = new Date(start); day.setDate(day.getDate() + i);
            const key = `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`;
            const label = document.createElement('label'); label.className = 'cursor-pointer';
            const input = document.createElement('input'); input.type = 'checkbox'; input.name = 'rest_days[]'; input.value = key;
            input.className = 'peer sr-only'; input.checked = prior.has(key) || initialRest.has(key);
            const badge = document.createElement('span'); badge.className = 'inline-flex min-h-11 items-center rounded-full border border-line px-4 text-sm peer-checked:border-sky peer-checked:bg-ice peer-focus-visible:outline-2 peer-focus-visible:outline-brand';
            badge.textContent = day.toLocaleDateString(undefined, { month: 'short', day: 'numeric', weekday: 'short' });
            label.append(input, badge); restDates.append(label);
        }
        if (count) initialRest.clear();
        updateRest();
    };
    const updateRest = () => {
        restSection.hidden = !restEnabled.checked;
        restDates.querySelectorAll('input').forEach(input => { input.disabled = !restEnabled.checked; });
        const selected = restEnabled.checked ? [...selectedRest()] : [];
        form.querySelector('[data-summary-rest]').textContent = String(selected.length);
        form.querySelector('[data-rest-summary]').textContent = selected.length ? selected.join(' · ') : 'No rest dates selected.';
        restEnabled.setCustomValidity('');
    };
    const updateModes = () => {
        const selected = new Set(selectedModes().map(input => input.value));
        const radios = [...form.querySelectorAll('[name="primary_transport_mode_id"]')];
        radios.forEach(radio => { radio.disabled = !selected.has(radio.value); if (radio.disabled) radio.checked = false; });
        if (selected.size && !radios.some(radio => radio.checked)) radios.find(radio => !radio.disabled).checked = true;
    };

    destinationList.addEventListener('change', updateDestination);
    destinationList.addEventListener('click', updateDestination);
    dates.forEach(date => date.addEventListener('change', updateDates));
    restEnabled.addEventListener('change', updateRest);
    restDates.addEventListener('change', updateRest);
    form.querySelectorAll('[name="transport_mode_ids[]"]').forEach(input => input.addEventListener('change', updateModes));
    form.querySelector('[name="traveler_type"][value="solo"]').closest('fieldset').addEventListener('change', event => {
        if (event.target.name === 'traveler_type' && event.target.value === 'solo') form.querySelector('[name="traveler_count"]').value = '1';
        if (event.target.name === 'traveler_type' && event.target.value === 'couple') form.querySelector('[name="traveler_count"]').value = '2';
    });
    form.querySelector('[name="budget_amount"]').addEventListener('input', event => {
        form.querySelector('[data-summary-budget]').textContent = event.target.value ? `NPR ${Number(event.target.value).toLocaleString()}` : '—';
    });
    links.forEach((link, index) => link.addEventListener('click', () => { if (index <= current || validate(current)) show(index); }));
    back.addEventListener('click', () => show(Math.max(0, current - 1)));
    next.addEventListener('click', () => { if (validate(current)) show(current + 1); });
    form.addEventListener('submit', event => {
        // A draft only needs its dates; the server checks the rest of what was filled in.
        if (event.submitter?.name === 'save_draft') {
            if (dates[0].value && dates[1].value) return;
            event.preventDefault();
            show(1);
            invalid(dates[0].value ? dates[1] : dates[0], 'A draft needs its start and end dates.');
            return;
        }
        for (let i = 0; i < steps.length; i++) {
            show(i);
            if (!validate(i)) { event.preventDefault(); return; }
        }
    });
    updateDestination(); updateDates(); updateModes(); show(0);
    form.querySelector('[data-summary-budget]').textContent = form.querySelector('[name="budget_amount"]').value ? `NPR ${Number(form.querySelector('[name="budget_amount"]').value).toLocaleString()}` : '—';
}
