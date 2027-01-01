/** Tabs that show one page section at a time. The address hash picks the tab, so links to a section keep working. */
export function initializeSectionTabs(root = document, win = window) {
    const nav = root.querySelector('[data-section-tabs]');
    if (!nav) return;
    const tabs = [...nav.querySelectorAll('a')].map(link => ({ link, section: root.querySelector(link.hash) })).filter(tab => tab.section);
    const show = (hash) => {
        const current = tabs.find(tab => tab.link.hash === hash) || tabs.find(tab => hash && tab.section.querySelector(hash)) || tabs[0];
        for (const tab of tabs) {
            tab.section.hidden = tab !== current;
            if (tab === current) tab.link.setAttribute('aria-current', 'true'); else tab.link.removeAttribute('aria-current');
        }
    };
    nav.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link) return;
        event.preventDefault();
        win.history.replaceState(win.history.state, '', link.hash);
        show(link.hash);
    });
    win.addEventListener('hashchange', () => show(win.location.hash));
    show(win.location.hash);
}

/** A click anywhere on a one-line row opens its details, except on its links and edit buttons. */
export function initializeRowDetails(root = document) {
    root.addEventListener('click', event => {
        const head = event.target.closest?.('[data-row-head]');
        if (!head || event.target.closest('a, .itinerary-edit-actions')) return;
        const details = head.parentElement.querySelector('[data-row-details]');
        if (!details) return;
        // Choosing a stop for the map always shows its details; a second click on the row closes them.
        details.open = event.target.closest('[data-itinerary-select]') ? true : !details.open;
    });
}

/** Month buttons on the festival calendar. */
export function initializeMonthFilter(root = document) {
    const filter = root.querySelector('[data-month-filter]');
    if (!filter) return;
    filter.hidden = false;
    filter.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        filter.querySelectorAll('button').forEach(other => other.setAttribute('aria-pressed', String(other === button)));
        root.querySelectorAll('[data-month]').forEach(month => { month.hidden = button.value !== '' && month.dataset.month !== button.value; });
    });
}
