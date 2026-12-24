export function initializeItineraryEditor(root) {
    if (!root.dataset.editUrl) return;
    const status = root.querySelector('[data-edit-status]');
    const lists = [...root.querySelectorAll('[data-edit-list]')];
    const removed = new Set();
    let dragged = null;
    let pointerDrag = null;
    let saving = false;
    const visits = list => [...list.querySelectorAll('[data-visit-id]')];
    const note = message => { status.textContent = message; };
    // Edits live only in this page until they are saved as a proposal, so leaving asks first.
    const changed = message => { root.dataset.unsaved = 'true'; note(message); };
    globalThis.window?.addEventListener('beforeunload', event => { if (root.dataset.unsaved) event.preventDefault(); });

    function move(card, direction) {
        const list = card.closest('[data-edit-list]');
        const siblings = visits(list);
        const index = siblings.indexOf(card);
        if (direction === 'up' && index > 0) list.insertBefore(card, siblings[index - 1]);
        else if (direction === 'down' && index + 1 < siblings.length) list.insertBefore(siblings[index + 1], card);
        else if (direction === 'previous' || direction === 'next') {
            const next = lists[lists.indexOf(list) + (direction === 'previous' ? -1 : 1)];
            if (!next) { note('There is no adjacent day in that direction.'); return; }
            next.append(card);
            root.querySelector(`[data-itinerary-context="${next.closest('[data-itinerary-day]').dataset.itineraryDay}"]`)?.click();
        } else { note('This visit is already at the edge of the day.'); return; }
        card.querySelector('.itinerary-drag-handle')?.focus();
        changed('Order changed locally. Save as a proposal to validate travel, hours, budget and day limits.');
    }

    const minutes = time => { const [hours, rest] = time.split(':').map(Number); return hours * 60 + rest; };

    function payload(optimizeDate = null) {
        const orders = {};
        const locks = {};
        const durations = {};
        const dayStarts = {};
        for (const list of lists) {
            dayStarts[list.dataset.editList] = list.closest('[data-itinerary-day]').querySelector('[data-day-start]').value;
            orders[list.dataset.editList] = visits(list).map(card => {
                const id = card.dataset.visitId;
                const start = card.querySelector('[data-visit-start]');
                const end = card.querySelector('[data-visit-end]');
                // An empty start frees the visit. The length is sent only when the end was changed.
                locks[id] = start?.value || null;
                if (end?.value && end.value !== end.defaultValue) {
                    const length = minutes(end.value) - minutes(start?.value || end.dataset.arrival);
                    if (!(length > 0)) throw new RangeError('The end of a visit must be after its start.');
                    durations[id] = length;
                }
                return id;
            });
        }
        return { input_revision: Number(root.dataset.editRevision), generation_head: Number(root.dataset.editHead) || null,
            orders, removed: [...removed], locks, durations, day_starts: dayStarts,
            ...(optimizeDate ? { optimize_date: optimizeDate } : {}) };
    }

    async function save(optimizeDate = null) {
        if (saving) return;
        let body;
        try { body = JSON.stringify(payload(optimizeDate)); } catch (exception) { note(exception.message); return; }
        saving = true;
        root.querySelectorAll('[data-save-itinerary], [data-optimize-day]').forEach(button => { button.disabled = true; });
        note(optimizeDate ? 'Optimizing and validating this day…' : 'Validating edits and saving a proposal…');
        try {
            const response = await fetch(root.dataset.editUrl, { method: 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body });
            const result = await response.json();
            if (!response.ok) {
                const detail = Object.values(result.errors || {}).flat()[0] || result.message || 'The edit could not be saved.';
                note(response.status === 409 ? `${detail} Reload this page before editing again.` : detail);
                return;
            }
            delete root.dataset.unsaved;
            // Come back to the day that was edited.
            const date = optimizeDate || lists.find(list => !list.closest('[data-itinerary-day]').hidden)?.dataset.editList;
            window.location.assign(date ? `${result.url}?date=${date}` : result.url);
        } catch {
            note('The proposal could not be saved. Check your connection and try again.');
        } finally {
            saving = false;
            root.querySelectorAll('[data-save-itinerary], [data-optimize-day]').forEach(button => { button.disabled = false; });
        }
    }

    root.addEventListener('click', event => {
        const button = event.target.closest?.('button');
        if (!button || saving) return;
        if (button.hasAttribute('data-save-itinerary')) save();
        else if (button.dataset.optimizeDay) save(button.dataset.optimizeDay);
        else if (button.hasAttribute('data-remove-visit')) {
            const card = button.closest('[data-visit-id]');
            removed.add(card.dataset.visitId); card.remove();
            changed('Optional visit removed locally. Save as a proposal to validate the remaining plan.');
        }
    });
    root.addEventListener('change', event => { if (event.target.matches('[data-day-start], [data-visit-start], [data-visit-end]')) changed('Timing changed locally. Save as a proposal to recalculate travel, arrivals, departures and costs.'); });
    // Keyboard alternative to dragging: up/down reorder, left/right move to the adjacent day.
    root.addEventListener('keydown', event => {
        const handle = event.target.closest?.('.itinerary-drag-handle');
        const direction = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'previous', ArrowRight: 'next' }[event.key];
        if (!handle || !direction || saving) return;
        event.preventDefault();
        move(handle.closest('[data-visit-id]'), direction);
    });
    // A visit dropped on a day in the side rail moves to the end of that day.
    const railList = target => {
        const id = target?.closest?.('[data-itinerary-context]')?.dataset.itineraryContext;
        return id ? lists.find(list => list.closest('[data-itinerary-day]').dataset.itineraryDay === id) : null;
    };
    root.addEventListener('dragstart', event => {
        const card = event.target.closest?.('[data-visit-id]');
        if (!card || saving) return;
        dragged = card; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', card.dataset.visitId);
    });
    root.addEventListener('dragover', event => {
        if (dragged && (event.target.closest?.('[data-edit-list]') || railList(event.target))) event.preventDefault();
    });
    root.addEventListener('drop', event => {
        const list = event.target.closest?.('[data-edit-list]') || railList(event.target);
        if (!dragged || !list) return;
        event.preventDefault();
        const target = event.target.closest?.('[data-visit-id]');
        if (target && target !== dragged) list.insertBefore(dragged, target);
        else list.append(dragged);
        dragged = null;
        changed('Order changed locally. Save as a proposal to validate it.');
    });
    root.addEventListener('dragend', () => { dragged = null; });
    root.addEventListener('pointerdown', event => {
        const handle = event.target.closest?.('.itinerary-drag-handle');
        if (!handle || saving) return;
        pointerDrag = { card: handle.closest('[data-visit-id]'), x: event.clientX, y: event.clientY };
        handle.setPointerCapture?.(event.pointerId);
        event.preventDefault();
    });
    root.addEventListener('pointerup', event => {
        if (!pointerDrag) return;
        const { card, x, y } = pointerDrag;
        pointerDrag = null;
        if (Math.hypot(event.clientX - x, event.clientY - y) < 10) return;
        const target = document.elementFromPoint(event.clientX, event.clientY);
        const list = target?.closest('[data-edit-list]') || railList(target);
        if (!list) return;
        const before = target.closest('[data-visit-id]');
        if (before && before !== card) list.insertBefore(card, before);
        else list.append(card);
        changed('Order changed locally. Save as a proposal to validate it.');
    });
    root.addEventListener('pointercancel', () => { pointerDrag = null; });
}
