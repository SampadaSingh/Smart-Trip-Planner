import { durationText } from '../duration.js';
import { LatestRequest, queryUrl, textElement } from './location-search.js';
import { placeKey, displayPlace, routePoint } from './place-record.js';
import { setPickerValue } from '../destination-picker.js';
import { summaryNodes, fullNodes, seasonNodes } from './place-details.js';

export function markerPlacesWithSelection(rows, selected, limit = 250) {
    const bounded = rows.slice(0, Math.max(1, limit));
    if (!selected || bounded.some((place) => placeKey(place) === placeKey(selected)) || selected.latitude === null || selected.longitude === null) return bounded;
    if (!Number.isFinite(Number(selected.latitude)) || !Number.isFinite(Number(selected.longitude))) return bounded;
    return [...bounded.slice(0, Math.max(0, limit - 1)), selected];
}

export function initializeDiscovery(root, manager) {
    const listeners = new AbortController();
    const on = (element, type, callback) => element?.addEventListener(type, callback, { signal: listeners.signal });
    const streams = Object.fromEntries(['places', 'suggestions', 'locations', 'route'].map((key) => [key, new LatestRequest()]));
    const search = root.querySelector('[data-place-search]');
    const list = root.querySelector('[data-place-list]');
    const pagination = root.querySelector('[data-place-pagination]');
    const status = root.querySelector('[data-search-status]');
    const details = root.querySelector('[data-selected-detail]');
    const suggestions = root.querySelector('[data-suggestions]');
    const routeStops = root.querySelector('[data-route-stops]');
    const routeLegs = root.querySelector('[data-route-legs]');
    const routeStatus = root.querySelector('[data-route-status]');
    let places = new Map((manager.config.places || []).map((row) => { const place = displayPlace(row); return [placeKey(place), place]; }));
    let selected = null;
    const trip = manager.config.trip;
    const dates = trip?.dates || [];
    const palette = ['#267520', '#b54756', '#6354b5', '#a86a16', '#2377a4', '#a34985', '#557829'];
    let activeDate = dates[0] || null;
    const dayColor = () => {
        const index = Math.max(0, dates.indexOf(activeDate));
        return palette[index] || `#${((index * 2654435761) >>> 0).toString(16).slice(0, 6).padStart(6, '0')}`;
    };
    const onDay = (stop) => !activeDate || (stop.visit_date || dates[0]) === activeDate;
    const dayChoices = () => tripChoices.filter((stop) => stop.is_selected && onDay(stop));
    const keepOtherDays = () => tripChoices.filter((stop) => !stop.is_selected || !onDay(stop));
    let tripChoices = trip?.selection.stops || [];
    let revision = trip?.selection.input_revision;
    let saving = false;
    let conflicted = false;
    let routePoints = dayChoices().map(routePoint);
    const dateLabel = (date, weekday = 'short') => {
        const value = new Date(`${date}T12:00:00Z`);
        const day = new Intl.DateTimeFormat('en-US', { weekday, timeZone: 'UTC' }).format(value);
        return `${day} ${value.getUTCMonth() + 1}/${value.getUTCDate()}`;
    };
    const dayTabs = root.querySelector('[data-day-tabs]');
    const dayButtons = dates.map((date, index) => {
        const button = textElement('button', '', 'explore-day-tab');
        button.type = 'button'; button.id = `explore-day-${index}`;
        button.setAttribute('role', 'tab');
        button.setAttribute('aria-controls', 'explore-day-plan');
        button.append(textElement('span', `Day ${index + 1}`), textElement('small', dateLabel(date)));
        on(button, 'click', () => switchDay(index));
        on(button, 'keydown', (event) => {
            const next = event.key === 'ArrowRight' ? (index + 1) % dates.length
                : event.key === 'ArrowLeft' ? (index + dates.length - 1) % dates.length
                : event.key === 'Home' ? 0 : event.key === 'End' ? dates.length - 1 : null;
            if (next === null || saving) return;
            event.preventDefault(); switchDay(next); dayButtons[next].focus();
        });
        dayTabs?.append(button);
        return button;
    });

    function switchDay(index) {
        if (saving || index < 0 || index >= dates.length) return;
        activeDate = dates[index];
        streams.route.destroy(); manager.route.clear(); renderRouteLegs();
        routePoints = dayChoices().map(routePoint);
        renderRouteStops();
        dayButtons[index]?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
        if (selected) select(selected, false);
        routeStatus.textContent = `Day ${index + 1} · ${activeDate}. Add places or show this day's connected route.`;
    }
    let expanded = false;
    let visitDate = null;
    const seasons = new Map();
    const chosenFromMap = new Map();
    const savedIds = new Set();
    let boundsTimer;
    let suggestionTimer;
    let destroyed = false;
    let suppressBoundsUntil = 0;
    let currentMode = 'search';
    let currentBounds;
    let nearbyCenter;
    let nearbyRadius;
    let draggedRouteIndex = null;
    let pointerRouteDrag = null;
    const fitPlaces = () => { suppressBoundsUntil = Date.now() + 1000; clearTimeout(boundsTimer); manager.fit(); };
    const filters = () => Object.fromEntries(new FormData(search));
    const error = (target, exception) => { target.textContent = exception.message || 'Unable to load this information. Try again.'; };
    const pointLabel = (point, index) => `${index + 1}. ${point.name}`;

    function renderRouteLegs(segments = []) {
        if (!routeLegs) return;
        routeLegs.replaceChildren();
        segments.forEach((segment, index) => {
            const from = routePoints[index]; const to = routePoints[index + 1];
            const item = textElement('li', `${pointLabel(from, index)} → ${pointLabel(to, index + 1)} · ${(segment.distance_meters / 1000).toFixed(2)} km · ${durationText(Math.max(1, segment.duration_seconds / 60))}`, 'route-leg-item');
            routeLegs.append(item);
        });
    }

    function routePayload(form) {
        return { points: routePoints.map(({ latitude, longitude, id }) => ({ latitude, longitude, ...(id === undefined ? {} : { id }) })), profile: new FormData(form).get('profile') };
    }

    async function showConnectedRoute(form, prefix = 'Connected route') {
        const previewPoints = [...routePoints];
        const resolved = (point) => point?.latitude !== null && point?.longitude !== null && Number.isFinite(Number(point?.latitude)) && Number.isFinite(Number(point?.longitude));
        if (previewPoints.length > (manager.config.maxRoutePoints || 10)) { routeStatus.textContent = 'The road preview supports at most 10 selected stops. Your saved stops are preserved.'; return false; }
        if (previewPoints.some((point) => !resolved(point))) { routeStatus.textContent = 'Some stops have unresolved coordinates. Review the trip before previewing.'; return false; }
        if (previewPoints.length < 2) { routeStatus.textContent = 'Add at least two stops to preview their road route.'; return false; }
        routeStatus.textContent = 'Calculating each attraction-to-attraction route…';
        manager.route.clear(); renderRouteLegs();
        try {
            const result = await streams.route.get(manager.config.routeSegmentsUrl || manager.config.routeUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify(routePayload(form)) });
            if (!result) return false;
            if (result.data.segments) {
                manager.route.showSegments(result.data.segments, previewPoints, dayColor());
                renderRouteLegs(result.data.segments);
            } else {
                manager.route.show(result.data.geometry, previewPoints, result.data.waypoints);
            }
            const travelLabel = new FormData(form).get('profile') === 'walking' ? 'walking' : 'driving';
            routeStatus.textContent = `${prefix}: ${(result.data.distance_meters / 1000).toFixed(2)} km ${travelLabel} · approximately ${durationText(result.data.duration_seconds / 60)}. Each leg is connected and listed below.`;
            return true;
        } catch (exception) { error(routeStatus, exception); return false; }
    }

    function clearSelection() {
        if (!selected) return;
        selected = null;
        details.hidden = true;
        details.classList?.remove?.('has-selection', 'is-expanded');
        manager.markers.select(null, false);
        for (const card of list.querySelectorAll('[data-place-card]')) card.classList.remove('is-selected');
    }

    // The one place where a selection changes: list cards, markers, search and nearby results all come here.
    function select(place, reveal = true, focus = false) {
        place = displayPlace(place);
        if (!selected || placeKey(selected) !== placeKey(place)) { expanded = false; visitDate = null; }
        selected = place;
        if (root.hasAttribute?.('data-planner-workspace') && focus) { root.dispatchEvent(new CustomEvent('planner:show-map')); manager.reveal?.(); }
        for (const card of list.querySelectorAll('[data-place-card]')) card.classList.toggle('is-selected', card.dataset.placeCard === placeKey(place));
        renderDetails();
        manager.markers.select(placeKey(place), reveal, details);
        if (focus) details.focus?.();
        for (const card of list.querySelectorAll('[data-place-card]')) if (card.dataset.placeCard === placeKey(place)) card.scrollIntoView({ block: 'nearest', behavior: 'auto' });
    }

    // What the button says once the place is already where the traveller wants it.
    function chosenLabel(place) {
        const id = place.record_type === 'source_place' ? chosenFromMap.get(place.id) : place.id;
        if (trip) return tripChoices.some((stop) => stop.id === id && stop.is_selected) ? 'Added to trip' : '';
        return savedIds.has(id) ? 'Saved' : '';
    }

    async function post(url, body) {
        const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: {
            'Accept': 'application/json', 'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        }, body: JSON.stringify(body) });
        const result = await response.json();
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'The place was not saved. Try again.');
        return result;
    }

    async function choosePlace(place, date) {
        const config = manager.config.selection;
        let chosen = place;
        if (config && place.record_type === 'source_place') {
            // A map place becomes an attraction first; only attractions can be saved or scheduled.
            const result = await post(config.mapPlaceUrl.replace('__ID__', place.id), { destination_id: Number(filters().destination_id) || null, save: !trip });
            chosen = displayPlace(result.data);
            chosenFromMap.set(place.id, chosen.id);
        } else if (config && !trip) {
            await post(config.saveUrl.replace('__ID__', place.id), {});
        }
        if (trip) return (chosenLabel(chosen) || await addRoutePoint(chosen, date)) ? 'Added to trip' : '';
        if (config) savedIds.add(chosen.id);
        const previewed = manager.config.routeUrl ? await addRoutePoint(chosen, date) : false;
        return config ? 'Saved' : previewed ? 'Stop added' : '';
    }

    // Fills the given box once the history for this spot arrives; nothing is shown if it cannot be read.
    function addSeason(place, box) {
        if (!manager.config.seasonUrl || place.latitude === null || place.longitude === null) return;
        const url = `${manager.config.seasonUrl}?${new URLSearchParams({
            latitude: place.latitude, longitude: place.longitude, indoor: place.indoor_outdoor === 'indoor' ? 1 : 0,
            name: place.name, category: place.category || '', town: place.destination || '',
        })}`;
        const month = Number((visitDate || activeDate || '').slice(5, 7)) || new Date().getMonth() + 1;
        const show = (data) => box.append(...seasonNodes(data, month));
        if (seasons.has(url)) { show(seasons.get(url)); return; }
        fetch(url, { headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : null))
            .then((result) => { if (result?.data?.best !== undefined) { seasons.set(url, result.data); show(result.data); } })
            .catch(() => {});
    }

    function renderDetails() {
        const place = selected;
        details.replaceChildren(textElement('p', place.category || 'Place', 'eyebrow'), textElement('h2', place.name));
        details.hidden = false;
        details.classList?.add?.('has-selection');
        details.classList?.toggle?.('is-expanded', expanded);
        if (place.image_url) {
            const image = document.createElement('img'); image.src = place.image_url; image.alt = place.name; image.loading = 'lazy'; image.className = 'planner-detail-photo'; details.append(image);
        }
        const season = textElement('div', '', 'planner-detail-season');
        // In the full view the best months sit with the other visiting facts.
        details.append(...(expanded ? fullNodes(place, [...places.values()], season) : [...summaryNodes(place), season]));
        addSeason(place, season);
        // Signed-in travellers keep the place (trip stop or saved place); visitors only add it to the route preview.
        const choosable = place.latitude !== null && place.longitude !== null && (place.record_type !== 'source_place'
            ? !!(manager.config.routeUrl || manager.config.selection)
            : manager.config.selection ? !!place.selectable : !trip && !!manager.config.routeUrl);
        const actions = textElement('div', '', 'planner-detail-actions');
        const notice = textElement('p', '', 'field-hint'); notice.setAttribute('role', 'status');
        if (choosable) {
            let addDate = visitDate || activeDate;
            if (dates.length) {
                const label = textElement('label', 'Visit on', 'field-hint');
                const picker = document.createElement('select');
                picker.setAttribute('aria-label', `Visit date for ${place.name}`);
                dates.forEach((date, index) => {
                    const option = textElement('option', `Day ${index + 1} · ${date}`);
                    option.value = date; picker.append(option);
                });
                picker.value = addDate;
                on(picker, 'change', () => { addDate = visitDate = picker.value; });
                label.append(picker); details.append(label);
            }
            const done = chosenLabel(place);
            const choose = textElement('button', done || (manager.config.selection && !trip ? 'Save place' : 'Select place'), 'button button-primary button-small'); choose.type = 'button'; choose.disabled = !!done;
            on(choose, 'click', async () => {
                choose.disabled = true; notice.textContent = '';
                try {
                    const label = await choosePlace(place, addDate);
                    if (label) choose.textContent = label; else { choose.disabled = false; notice.textContent = routeStatus.textContent; }
                } catch (exception) { choose.disabled = false; error(notice, exception); }
            });
            actions.append(choose);
        }
        const more = textElement('button', expanded ? 'Back to summary' : 'Full details', 'text-link planner-detail-toggle'); more.type = 'button';
        more.setAttribute('aria-expanded', String(expanded));
        on(more, 'click', () => {
            expanded = !expanded;
            renderDetails();
            details.scrollTop = 0;
        });
        actions.append(more);
        details.append(actions, notice);
        const close = textElement('button', '×', 'planner-detail-close'); close.type = 'button'; close.setAttribute('aria-label', 'Close place details');
        on(close, 'click', clearSelection);
        details.append(close);
    }

    function renderPlaces(data, message, meta = null) {
        const rows = (data || []).map(displayPlace);
        places = new Map(rows.map((place) => [placeKey(place), place]));
        list.replaceChildren();
        // Unnamed places are drawn on the map but not listed.
        const listed = rows.filter((place) => !place.unnamed);
        for (const place of listed) {
            const article = textElement('article', '', 'place-list-item'); article.dataset.placeCard = placeKey(place);
            const copy = textElement('div', '', 'planner-place-copy');
            const symbol = place.image_url ? document.createElement('img') : textElement('span', '⌖', 'planner-place-symbol');
            if (place.image_url) { symbol.src = place.image_url; symbol.alt = ''; symbol.loading = 'lazy'; symbol.className = 'planner-place-thumb'; }
            else symbol.setAttribute('aria-hidden', 'true');
            copy.append(textElement('span', place.category || 'Place', 'eyebrow'));
            const heading = textElement('h2', ''); const buttonName = textElement('button', place.name, 'place-name-button'); buttonName.type = 'button'; buttonName.dataset.selectPlace = placeKey(place); heading.append(buttonName); copy.append(heading);
            copy.append(textElement('p', `${place.destination || ''}`));
            if (place.description) {
                copy.append(textElement('p', place.description.slice(0, 180)));
            } else if (place.fact_summary) {
                copy.append(textElement('p', place.fact_summary.slice(0, 180), 'field-hint'));
            }
            if (place.image_url && place.image_attribution) copy.append(textElement('p', place.image_attribution, 'field-hint'));
            if (place.distance_meters !== null && place.distance_meters !== undefined) copy.append(textElement('p', `${(place.distance_meters / 1000).toFixed(2)} km straight-line distance`, 'field-hint'));
            const button = textElement('button', 'Show on map', 'text-link'); button.type = 'button'; button.dataset.selectPlace = placeKey(place); copy.append(button); article.append(symbol, copy); list.append(article);
            if (place.record_type === 'attraction' && manager.config.itineraryAdd) {
                const form = document.createElement('form'); form.method = 'POST'; form.action = manager.config.itineraryAdd.url; form.dataset.addToDate = ''; form.className = 'mt-2 flex flex-wrap items-center gap-2';
                for (const [name, value] of Object.entries({ _token: document.querySelector('meta[name="csrf-token"]').content, input_revision: manager.config.itineraryAdd.revision, generation_head: manager.config.itineraryAdd.head || '', attraction_id: place.id })) {
                    const input = document.createElement('input'); input.type = 'hidden'; input.name = name; input.value = value; form.append(input);
                }
                const label = textElement('label', `Trip date for ${place.name}`, 'sr-only'); const select = document.createElement('select'); select.name = 'date'; select.id = `add-day-${place.id}`; label.htmlFor = select.id;
                for (const day of manager.config.itineraryAdd.days) { const option = document.createElement('option'); option.value = day.date; option.textContent = `Day ${day.number} · ${day.date}`; select.append(option); }
                const add = textElement('button', 'Add to date', 'button button-outline button-small'); add.type = 'submit'; form.append(label, select, add); copy.append(form);
            }
        }
        if (!listed.length) list.append(textElement('p', 'No matching places. Try a smaller area, another destination or category.', 'empty-state'));
        manager.setPlaces(markerPlacesWithSelection(rows, selected, manager.config.markerLimit || 250));
        pagination.replaceChildren();
        if (meta && (meta.last_page > 1 || meta.current_page > 1 || meta.has_more)) {
            for (const [label, page] of [['Previous', meta.current_page - 1], ['Next', meta.current_page + 1]]) {
                if (page < 1 || (meta.last_page !== undefined ? page > meta.last_page : label === 'Next' && !meta.has_more)) continue;
                const button = textElement('button', label, 'button button-outline button-small'); button.type = 'button'; on(button, 'click', () => currentMode === 'nearby' ? searchNearby(page) : currentMode === 'bounds' ? searchBounds(page) : searchPlaces(page)); pagination.append(button);
            }
            pagination.append(textElement('span', `Page ${meta.current_page}${meta.last_page ? ` of ${meta.last_page}` : ''}`, 'field-hint'));
        }
        status.textContent = message;
        const resultCount = root.querySelector('[data-result-count]');
        if (resultCount) resultCount.textContent = meta?.total ?? listed.length;
        if (selected) select(places.get(placeKey(selected)) || selected, false);
    }

    async function searchPlaces(page = 1) {
        currentMode = 'search';
        clearTimeout(boundsTimer);
        selected = null;
        manager.markers.select(null, false);
        details.replaceChildren(textElement('h2', 'Select a place'), textElement('p', 'Choose a place from the list or map to inspect its details.'));
        details.hidden = true;
        details.classList?.remove?.('has-selection');
        status.textContent = 'Searching local places…';
        try {
            const result = await streams.places.get(queryUrl(manager.config.searchUrl, { ...filters(), page }));
            if (!result) return;
            renderPlaces(result.data, result.meta.total === undefined ? `${result.data.length} places on this page${result.meta.has_more ? '; more available' : ''}.` : `${result.meta.total} places.`, result.meta);
            fitPlaces(); suggestions.hidden = true;
            const chosen = filters();
            // The server swaps an empty attraction list for places near the destination.
            if (!result.data.length && chosen.catalog === 'attractions' && chosen.destination_id && !chosen.q && !chosen.category_id) { search.submit(); return; }
            const stateUrl = queryUrl(search.action, { ...filters(), page }); history.replaceState({}, '', stateUrl);
            if (!result.data.length && result.destinations?.length) {
                status.textContent = `Found ${result.destinations.length} destination matches. Select one from the suggestions or destination filter.`;
                renderSuggestions(result);
            }
        } catch (exception) { error(status, exception); }
    }

    async function searchBounds(page = 1) {
        clearTimeout(boundsTimer);
        currentMode = 'bounds';
        const bounds = manager.map.getBounds();
        const west = ((bounds.getWest() + 180) % 360 + 360) % 360 - 180;
        const east = ((bounds.getEast() + 180) % 360 + 360) % 360 - 180;
        status.textContent = 'Searching visible local map area…';
        try {
            if (page === 1) currentBounds = { south: Math.max(-90, bounds.getSouth()), north: Math.min(90, bounds.getNorth()), west, east };
            const result = await streams.places.get(queryUrl(manager.config.boundsUrl, { ...filters(), ...currentBounds, page }));
            if (result) renderPlaces(result.data, result.truncated ? 'This area has more places. Zoom in or filter to see a complete selection.' : `${result.data.length} places in this map area.`, result.meta);
        } catch (exception) { error(status, exception); }
    }

    function renderSuggestions(result) {
        suggestions.replaceChildren();
        for (const destination of result.destinations || []) {
            const item = textElement('li', ''); const button = textElement('button', `${destination.name} · Destination`, 'quiet-button'); button.type = 'button';
            on(button, 'click', () => { const picker = search.querySelector('[data-destination-picker]'); if (picker) setPickerValue(picker, destination.id, destination.name); else if (search.elements.destination_id) search.elements.destination_id.value = destination.id; search.elements.q.value = ''; searchPlaces(); }); item.append(button); suggestions.append(item);
        }
        for (const place of (result.data || []).slice(0, 5).map(displayPlace)) {
            const item = textElement('li', ''); const button = textElement('button', place.name, 'quiet-button'); button.type = 'button';
            on(button, 'click', () => {
                places.set(placeKey(place), place);
                manager.setPlaces(markerPlacesWithSelection([...places.values()], place, manager.config.markerLimit || 250));
                suggestions.hidden = true;
                select(place, true, true);
            });
            item.append(button); suggestions.append(item);
        }
        suggestions.hidden = !suggestions.children.length;
    }

    async function saveChoices(choices) {
        if (!trip) return true;
        if (saving || conflicted) return false;
        saving = true;
        routeStatus.textContent = 'Saving trip stops…';
        root.querySelectorAll('[data-route-stops] button, [data-route-clear]').forEach((button) => { button.disabled = true; });
        try {
            const response = await fetch(trip.stopsUrl, { method: 'PUT', credentials: 'same-origin', headers: {
                'Accept': 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            }, body: JSON.stringify({ input_revision: revision, stops: choices.map((stop) => ({
                attraction_id: stop.attraction_id || stop.id, preference_type: stop.preference_type || 'preferred', is_selected: !!stop.is_selected,
                ...(dates.length ? { visit_date: stop.visit_date || dates[0] } : {}),
            })) }) });
            const result = await response.json();
            if (!response.ok) {
                if (response.status === 409) conflicted = true;
                throw new Error(response.status === 409 ? 'This trip changed in another tab. Reload before editing; these changes were not saved.' : (Object.values(result.errors || {}).flat()[0] || result.message || 'Stops were not saved. Try again.'));
            }
            revision = result.input_revision;
            tripChoices = result.stops;
            routePoints = dayChoices().map(routePoint);
            manager.route.clear(); streams.route.destroy(); renderRouteLegs(); renderRouteStops();
            if (selected) select(selected, false);
            // "Add to date" still holds the old trip revision; the saved choice now does that job.
            manager.config.itineraryAdd = null;
            list.querySelectorAll('[data-add-to-date]').forEach((form) => form.remove());
            routeStatus.textContent = trip.itineraryUrl
                ? 'Saved to this trip. Open your itinerary and it is added there.'
                : 'Saved to this trip. Generate an itinerary to schedule it.';
            return true;
        } catch (exception) {
            error(routeStatus, exception);
            return false;
        } finally {
            saving = false;
            renderRouteStops();
            const clear = root.querySelector('[data-route-clear]'); if (clear) clear.disabled = conflicted;
        }
    }

    async function addRoutePoint(place, visitDate = activeDate) {
        if (saving || conflicted) return;
        if (trip) {
            if (place.record_type !== 'attraction') { routeStatus.textContent = 'This place cannot be saved to a trip yet. Choose one from Attractions.'; return; }
            if (tripChoices.some((stop) => stop.id === place.id && stop.is_selected)) { routeStatus.textContent = 'This stop is already selected.'; return; }
            if (tripChoices.some((stop) => stop.id === place.id && stop.preference_type === 'excluded')) { routeStatus.textContent = 'This attraction is excluded. Change its priority on the trip page before adding it.'; return; }
            const choices = tripChoices.filter((stop) => stop.id !== place.id);
            choices.push({ ...place, preference_type: 'preferred', is_selected: true, visit_date: visitDate });
            if (root.hasAttribute?.('data-planner-workspace')) root.dispatchEvent(new CustomEvent('planner:show-route'));
            return await saveChoices(choices);
        }
        if (routePoints.some((point) => point.id === routePoint(place).id && point.id !== undefined)) { routeStatus.textContent = 'This stop is already selected.'; return; }
        if (routePoints.length >= 10) { routeStatus.textContent = 'A route preview supports up to 10 stops. Remove a stop first.'; return; }
        if (!Number.isFinite(Number(place.latitude)) || !Number.isFinite(Number(place.longitude))) return;
        routePoints.push(routePoint(place));
        manager.route.clear(); streams.route.destroy(); renderRouteStops();
        routeStatus.textContent = 'Stops changed. Calculate the road route to update the preview.';
        if (root.hasAttribute?.('data-planner-workspace')) root.dispatchEvent(new CustomEvent('planner:show-route'));
        return true;
    }

    function renderRouteStops() {
        routeStops?.replaceChildren();
        root.style?.setProperty('--explore-day-color', dayColor());
        manager.markers.setRoutePoints?.(routePoints, dayColor());
        dayButtons.forEach((button, index) => {
            const isActive = dates[index] === activeDate;
            button.setAttribute('aria-selected', String(isActive));
            button.tabIndex = isActive ? 0 : -1;
            button.disabled = saving;
        });
        const dateHeading = root.querySelector('[data-day-date]');
        if (dateHeading && activeDate) dateHeading.textContent = `Day ${dates.indexOf(activeDate) + 1} · ${activeDate.replaceAll('-', '/')}`;
        const daySummary = root.querySelector('[data-day-summary]');
        if (daySummary) daySummary.textContent = `${routePoints.length} ${routePoints.length === 1 ? 'place' : 'places'} listed on this day`;
        if (activeDate) routeStops?.setAttribute('aria-labelledby', `explore-day-${dates.indexOf(activeDate)}`);
        root.querySelectorAll('[data-route-count]').forEach((count) => { count.textContent = routePoints.length; });
        const empty = root.querySelector('[data-route-empty]');
        if (empty) empty.hidden = routePoints.length > 0;
        routePoints.forEach((point, index) => {
            const label = `${point.name} (${index === 0 ? 'Origin' : index === routePoints.length - 1 ? 'Destination' : 'Stop'}) `;
            const item = textElement('li', '');
            item.draggable = !saving && !conflicted;
            item.dataset.routeIndex = index;
            item.classList.add('route-stop-item');
            item.append(textElement('span', root.hasAttribute?.('data-planner-workspace') ? label : `${index + 1}. ${label}`, 'route-stop-name'));
            const handle = textElement('button', '⋮⋮', 'route-drag-handle');
            handle.type = 'button'; handle.title = `Drag ${point.name} to reorder`; handle.setAttribute('aria-label', `Drag ${point.name} to reorder`);
            item.append(handle, textElement('span', '', 'route-stop-break'));
            on(item, 'dragstart', (event) => {
                if (saving || conflicted) return;
                draggedRouteIndex = index;
                item.classList.add('is-dragging');
                event.dataTransfer?.setData('text/plain', String(index));
                if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
            });
            on(item, 'dragover', (event) => {
                if (draggedRouteIndex === null || draggedRouteIndex === index) return;
                event.preventDefault();
                if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
            });
            on(item, 'drop', async (event) => {
                event.preventDefault();
                const from = draggedRouteIndex;
                draggedRouteIndex = null;
                if (from === null || from === index || from < 0 || from >= routePoints.length) return;
                await reorderRoutePoints(from, index);
            });
            on(item, 'dragend', () => {
                draggedRouteIndex = null;
                item.classList.remove('is-dragging');
            });
            on(handle, 'pointerdown', (event) => {
                if (saving || conflicted) return;
                pointerRouteDrag = { index, x: event.clientX, y: event.clientY };
                handle.setPointerCapture?.(event.pointerId);
                event.preventDefault();
            });
            const remove = textElement('button', 'Remove', 'text-link'); remove.type = 'button'; remove.disabled = saving || conflicted; remove.setAttribute('aria-label', `Remove ${point.name}`);
            on(remove, 'click', async () => {
                if (trip) {
                    const choice = tripChoices.find((stop) => placeKey(stop) === point.id);
                    if (choice?.preference_type === 'must_visit') { routeStatus.textContent = 'This stop is mandatory. Change its priority on the trip page before removing it.'; return; }
                    await saveChoices(tripChoices.filter((stop) => placeKey(stop) !== point.id)); return;
                }
                routePoints.splice(index, 1); manager.route.clear(); streams.route.destroy(); renderRouteStops(); routeStatus.textContent = 'Stops changed. Calculate the updated road route.'; }); item.append(remove);
            if (trip) {
                for (const [label, offset] of [['Move up', -1], ['Move down', 1]]) {
                    const move = textElement('button', label, 'text-link'); move.type = 'button';
                    move.disabled = conflicted || saving || index + offset < 0 || index + offset >= routePoints.length;
                    on(move, 'click', async () => {
                        if (saving || conflicted || index + offset < 0 || index + offset >= routePoints.length) return;
                        const selectedChoices = dayChoices();
                        [selectedChoices[index], selectedChoices[index + offset]] = [selectedChoices[index + offset], selectedChoices[index]];
                        await saveChoices([...selectedChoices, ...keepOtherDays()]);
                    }); item.append(move);
                }
                const choice = tripChoices.find((stop) => placeKey(stop) === point.id);
                if (choice && !choice.readiness.ready) item.append(textElement('small', 'Some details are missing · check before you go', 'field-hint'));
                if (choice?.preference_type === 'must_visit') item.append(textElement('small', 'Mandatory', 'field-hint'));
                if (dates.length > 1) {
                    const moveDay = document.createElement('select');
                    moveDay.setAttribute('aria-label', `Move ${point.name} to day`);
                    dates.forEach((date, dayIndex) => {
                        const option = textElement('option', `Day ${dayIndex + 1} · ${date}`);
                        option.value = date; moveDay.append(option);
                    });
                    moveDay.value = activeDate; moveDay.disabled = saving || conflicted;
                    on(moveDay, 'change', async () => {
                        await saveChoices(tripChoices.map((stop) => placeKey(stop) === point.id ? { ...stop, visit_date: moveDay.value } : stop));
                    });
                    item.append(moveDay);
                }
            }
            routeStops.append(item);
        });
    }

    async function reorderRoutePoints(from, to) {
        if (from === to || from < 0 || to < 0 || from >= routePoints.length || to >= routePoints.length) return;
        const orderedPoints = [...routePoints];
        const [moved] = orderedPoints.splice(from, 1);
        orderedPoints.splice(to, 0, moved);
        if (trip) {
            const selectedById = new Map(dayChoices().map((stop) => [placeKey(stop), stop]));
            const orderedChoices = orderedPoints.map((routeStop) => selectedById.get(routeStop.id)).filter(Boolean);
            await saveChoices([...orderedChoices, ...keepOtherDays()]);
        } else {
            routePoints = orderedPoints;
            manager.route.clear(); streams.route.destroy(); renderRouteStops();
            routeStatus.textContent = 'Stop order changed. Calculate the updated road route.';
        }
    }

    on(root, 'pointerup', async (event) => {
        if (!pointerRouteDrag) return;
        const drag = pointerRouteDrag; pointerRouteDrag = null;
        if (Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < 8) return;
        const target = document.elementFromPoint(event.clientX, event.clientY)?.closest?.('[data-route-index]');
        if (target) await reorderRoutePoints(drag.index, Number(target.dataset.routeIndex));
    });
    on(root, 'pointercancel', () => { pointerRouteDrag = null; });

    on(search, 'submit', (event) => { event.preventDefault(); searchPlaces(); });
    on(search.elements.q, 'input', () => {
        clearTimeout(suggestionTimer); streams.suggestions.destroy();
        if (search.elements.q.value.trim().length < 2) { suggestions.hidden = true; return; }
        suggestionTimer = setTimeout(async () => { try { const result = await streams.suggestions.get(queryUrl(manager.config.searchUrl, { ...filters(), q: search.elements.q.value.trim(), page: 1 })); if (result) renderSuggestions(result); } catch { suggestions.hidden = true; } }, 300);
    });
    on(search.elements.q, 'keydown', (event) => { if (event.key === 'Escape') suggestions.hidden = true; });
    on(root, 'click', (event) => {
        const headingLink = event.target.closest?.('[data-place-card] h2 a');
        if (headingLink) {
            const key = headingLink.closest('[data-place-card]')?.dataset.placeCard;
            if (places.has(key)) {
                event.preventDefault();
                select(places.get(key), true, true);
            }
            return;
        }
        const button = event.target.closest('[data-select-place]');
        if (button && places.has(button.dataset.selectPlace)) {
            select(places.get(button.dataset.selectPlace), true, true);
            return;
        }
        // The whole card opens the place, apart from its own links and controls.
        const card = event.target.closest('[data-place-card]');
        if (card && places.has(card.dataset.placeCard) && !event.target.closest('a, button, input, select, label, form')) {
            select(places.get(card.dataset.placeCard), true, true);
        }
    });
    on(root, 'map:select', (event) => select(event.detail.place, false, event.detail.focus));
    const onMapClick = () => clearSelection();
    manager.map.on('click', onMapClick);
    on(root.querySelector('[data-search-bounds]'), 'click', () => searchBounds());
    on(root.querySelector('[data-catalog-switch]'), 'change', () => search.submit());
    async function searchNearby(page = 1) {
        currentMode = 'nearby';
        clearTimeout(boundsTimer);
        const center = selected?.latitude !== null && selected?.latitude !== undefined ? selected : { latitude: manager.map.getCenter().lat, longitude: manager.map.getCenter().lng };
        if (page === 1) { nearbyCenter = center; nearbyRadius = root.querySelector('[data-nearby-radius]').value; }
        status.textContent = 'Finding nearby local places…';
        try {
            const result = await streams.places.get(queryUrl(manager.config.nearbyUrl, { ...filters(), latitude: nearbyCenter.latitude, longitude: nearbyCenter.longitude, radius: nearbyRadius, page }));
            if (result) { renderPlaces(result.data, result.truncated ? 'Dense area: narrow the radius or filters. Distances are straight-line proximity.' : `${result.data.length} nearby places, ordered by straight-line distance.`, result.meta); fitPlaces(); }
        } catch (exception) { error(status, exception); }
    }
    on(root.querySelector('[data-search-nearby]'), 'click', () => searchNearby());
    // Viewport movement must not replace a selected destination's results or trigger provider traffic.
    // Searching the visible map remains an explicit 'Search this area' action.
    const onMove = () => { clearTimeout(boundsTimer); };
    manager.map.on('moveend', onMove);
    const locationStatus = root.querySelector('[data-location-status]');
    const locationResults = root.querySelector('[data-location-results]');
    function showLocations(rows) {
        locationResults.replaceChildren();
        for (const place of rows) {
            const item = textElement('li', ''); const button = textElement('button', place.name, 'text-link'); button.type = 'button';
            on(button, 'click', () => { manager.map.setView([place.latitude, place.longitude], 14); addRoutePoint(place); }); item.append(button); locationResults.append(item);
        }
        locationStatus.textContent = rows.length ? 'Select a result to center the map and add it as a route stop.' : 'No locations found.';
    }
    on(root.querySelector('[data-location-search]'), 'submit', async (event) => {
        event.preventDefault(); locationStatus.textContent = 'Finding location…';
        try { const result = await streams.locations.get(queryUrl(manager.config.geocodeUrl, { q: new FormData(event.currentTarget).get('q') })); if (result) showLocations(result.data); } catch (exception) { error(locationStatus, exception); }
    });
    on(root.querySelector('[data-reverse-location]'), 'click', async () => {
        locationStatus.textContent = 'Identifying map center…';
        const center = manager.map.getCenter();
        try { const result = await streams.locations.get(queryUrl(manager.config.reverseUrl, { latitude: center.lat, longitude: center.lng })); if (result) showLocations([result.data]); } catch (exception) { error(locationStatus, exception); }
    });
    on(root.querySelector('[data-route-clear]'), 'click', async () => {
        if (trip) {
            if (dayChoices().some((stop) => stop.preference_type === 'must_visit')) { routeStatus.textContent = 'Mandatory stops must remain selected. Change their priority on the trip page first.'; return; }
            await saveChoices(keepOtherDays()); return;
        }
        routePoints = []; streams.route.destroy(); manager.route.clear(); renderRouteStops(); routeStatus.textContent = 'Select an origin and destination to begin.'; });
    on(root.querySelector('[data-route-form]'), 'submit', async (event) => {
        event.preventDefault();
        await showConnectedRoute(event.currentTarget);
    });
    on(root.querySelector('[data-route-optimize]'), 'click', async () => {
        const form = root.querySelector('[data-route-form]');
        if (!form || routePoints.length < 3) { routeStatus.textContent = 'Add at least three stops before optimizing.'; return; }
        routeStatus.textContent = 'Finding a shorter and faster attraction order…';
        try {
            // Saved choices may be visited in any order. A route the traveller built keeps its origin and destination.
            const result = await streams.route.get(manager.config.routeOptimizeUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ ...routePayload(form), free_ends: !!trip }) });
            if (!result) return;
            const { initial_duration_seconds: before, optimized_duration_seconds: after, initial_distance_meters: beforeMeters, optimized_distance_meters: afterMeters } = result.data;
            if (before != null && after >= before) { await showConnectedRoute(form, 'No shorter order was found. Current route'); return; }
            const byId = new Map(routePoints.map((point, index) => [String(point.id ?? `point:${index}`), point]));
            const ordered = result.data.order.map((id) => byId.get(String(id))).filter(Boolean);
            if (ordered.length !== routePoints.length) throw new Error('The optimized route returned an incomplete attraction order.');
            if (trip) {
                const selectedById = new Map(tripChoices.filter((stop) => stop.is_selected).map((stop) => [String(placeKey(stop)), stop]));
                if (!await saveChoices([...ordered.map((point) => selectedById.get(String(point.id))).filter(Boolean), ...keepOtherDays()])) return;
            } else {
                routePoints = ordered;
                renderRouteStops();
            }
            await showConnectedRoute(form, before == null ? 'The earlier order had no complete route. New order'
                : `Better order found: ${durationText(before / 60, false)} → ${durationText(after / 60, false)}, ${(beforeMeters / 1000).toFixed(2)} → ${(afterMeters / 1000).toFixed(2)} km. New order`);
        } catch (exception) { error(routeStatus, exception); }
    });

    renderRouteStops();
    if (trip) routeStatus.textContent = 'Loaded saved trip stops. Changes save immediately.';
    return { destroy() { destroyed = true; listeners.abort(); clearTimeout(boundsTimer); clearTimeout(suggestionTimer); manager.map.off('click', onMapClick); manager.map.off('moveend', onMove); Object.values(streams).forEach((stream) => stream.destroy()); } };
}
