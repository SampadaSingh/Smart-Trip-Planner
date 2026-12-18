// Search-as-you-type destination picker (see components/destination-picker.blade.php).
// Uses event delegation so pickers added later (e.g. cloned trip destination rows) work too.

let sequence = 0;
const timers = new WeakMap();
const controllers = new WeakMap();

const parts = (root) => ({
    text: root.querySelector('[data-picker-text]'),
    value: root.querySelector('[data-picker-value]'),
    list: root.querySelector('[data-picker-list]'),
});

function close(root) {
    const { text, list } = parts(root);
    list.hidden = true;
    list.replaceChildren();
    text.setAttribute('aria-expanded', 'false');
    text.removeAttribute('aria-activedescendant');
}

export function setPickerValue(root, id, name) {
    const { text, value } = parts(root);
    text.value = name ?? '';
    value.value = id ?? '';
    text.setCustomValidity('');
    close(root);
    value.dispatchEvent(new Event('change', { bubbles: true }));
    root.dispatchEvent(new CustomEvent('destination-picked', { bubbles: true, detail: { id: value.value, name: text.value } }));
}

function render(root, items) {
    const { text, list } = parts(root);
    if (!list.id) list.id = `destination-picker-list-${++sequence}`;
    text.setAttribute('aria-controls', list.id);
    list.replaceChildren();
    const exclude = root.dataset.exclude;
    const usable = items.filter((item) => String(item.id) !== exclude);
    if (!usable.length) {
        const empty = document.createElement('li');
        empty.className = 'px-3 py-2 text-sm text-muted';
        empty.textContent = 'No matching destination.';
        list.append(empty);
    }
    usable.forEach((item, index) => {
        const option = document.createElement('li');
        option.id = `${list.id}-${index}`;
        option.setAttribute('role', 'option');
        option.className = 'quiet-button cursor-pointer';
        option.dataset.id = item.id;
        option.dataset.name = item.name;
        option.textContent = item.label;
        list.append(option);
    });
    list.hidden = false;
    text.setAttribute('aria-expanded', 'true');
}

async function search(root) {
    const { text } = parts(root);
    const term = text.value.trim();
    controllers.get(root)?.abort();
    if (!term) { close(root); return; }
    const controller = new AbortController();
    controllers.set(root, controller);
    const url = new URL(root.dataset.url, window.location.origin);
    url.searchParams.set('q', term);
    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
        if (!response.ok) throw new Error(`Lookup failed (${response.status})`);
        const result = await response.json();
        if (!controller.signal.aborted && text.value.trim() === term) render(root, result.data || []);
    } catch (error) {
        if (error.name !== 'AbortError' && !controller.signal.aborted) {
            const { list } = parts(root);
            list.replaceChildren();
            const message = document.createElement('li');
            message.className = 'px-3 py-2 text-sm text-error';
            message.textContent = 'Destinations could not be loaded. Please try again.';
            list.append(message); list.hidden = false;
            text.setAttribute('aria-expanded', 'true');
        }
    }
}

function move(root, step) {
    const { text, list } = parts(root);
    const options = [...list.querySelectorAll('[role="option"]')];
    if (!options.length) return;
    const current = options.findIndex((option) => option.getAttribute('aria-selected') === 'true');
    const next = (current + step + options.length) % options.length;
    options.forEach((option, index) => {
        option.setAttribute('aria-selected', String(index === next));
        option.classList.toggle('bg-ice', index === next);
    });
    text.setAttribute('aria-activedescendant', options[next].id);
    options[next].scrollIntoView({ block: 'nearest' });
}

export function initializeDestinationPickers() {
    document.addEventListener('input', (event) => {
        const root = event.target.closest?.('[data-destination-picker]');
        if (!root || !event.target.matches('[data-picker-text]')) return;
        const { text, value } = parts(root);
        controllers.get(root)?.abort();
        close(root);
        text.setCustomValidity('');
        // Typing invalidates the previous choice until a suggestion is picked again.
        if (value.value) { value.value = ''; value.dispatchEvent(new Event('change', { bubbles: true })); }
        clearTimeout(timers.get(root));
        timers.set(root, setTimeout(() => search(root), 200));
    });

    document.addEventListener('mousedown', (event) => {
        const option = event.target.closest?.('[data-destination-picker] [role="option"]');
        if (!option) return;
        event.preventDefault();
        setPickerValue(option.closest('[data-destination-picker]'), option.dataset.id, option.dataset.name);
    });

    document.addEventListener('keydown', (event) => {
        const root = event.target.closest?.('[data-destination-picker]');
        if (!root || !event.target.matches('[data-picker-text]')) return;
        const { list } = parts(root);
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list.hidden) search(root); else move(root, event.key === 'ArrowDown' ? 1 : -1);
        } else if (event.key === 'Enter' && !list.hidden) {
            const active = list.querySelector('[aria-selected="true"]') || list.querySelector('[role="option"]');
            if (active) { event.preventDefault(); setPickerValue(root, active.dataset.id, active.dataset.name); }
        } else if (event.key === 'Escape') {
            close(root);
        }
    });

    document.addEventListener('focusout', (event) => {
        const root = event.target.closest?.('[data-destination-picker]');
        if (!root || !event.target.matches('[data-picker-text]')) return;
        setTimeout(() => {
            if (root.contains(document.activeElement)) return;
            close(root);
            const { text, value } = parts(root);
            if (!text.value.trim() && value.value) setPickerValue(root, '', '');
        }, 120);
    });

    // A typed name that was never picked from the suggestions is not a destination.
    document.addEventListener('submit', (event) => {
        for (const root of event.target.querySelectorAll?.('[data-destination-picker]') || []) {
            const { text, value } = parts(root);
            if (text.value.trim() && !value.value) {
                text.setCustomValidity('Choose a destination from the suggestions.');
                text.reportValidity();
                event.preventDefault();
                return;
            }
            text.setCustomValidity('');
        }
    }, true);
}
