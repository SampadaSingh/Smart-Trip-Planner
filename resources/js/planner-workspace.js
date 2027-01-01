export function initializePlannerWorkspace(root) {
    if (!root) return;
    const compactMap = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
        ? window.matchMedia('(max-width: 760px)') : null;
    const changeView = (view) => {
        root.dataset.view = view;
        root.querySelectorAll('[data-planner-view]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.plannerView === view)));
        root.dispatchEvent(new CustomEvent('planner:resize', { bubbles: true }));
    };
    root.querySelectorAll('[data-planner-view]').forEach((button) => {
        button.addEventListener('click', () => changeView(button.dataset.plannerView));
    });
    const form = root.querySelector?.('[data-place-search]');
    const chips = () => root.querySelectorAll('[data-planner-category]');
    const categoryField = () => form.elements.category_id || form.elements.category;
    const clearButton = root.querySelector?.('[data-clear-filters]');
    // Everything that narrows the results; the trip and the catalog choice are not filters.
    const filterFields = () => Array.from(form?.querySelectorAll?.('[name]') || []).filter((field) => !['trip_id', 'catalog'].includes(field.name));
    // The filters behind the Filters button are counted on it; search, place and category show their own state.
    const filterCount = root.querySelector?.('[data-filter-count]');
    const filterPanel = filterCount?.closest('details');
    const isSet = (field) => (field.type === 'checkbox' ? field.checked : field.value);
    const refreshFilters = () => {
        if (filterCount) {
            const count = filterFields().filter((field) => filterPanel.contains(field) && field !== categoryField() && isSet(field)).length;
            filterCount.hidden = count === 0;
            filterCount.textContent = String(count);
        }
        const category = form && categoryField();
        if (category) chips().forEach((chip) => chip.setAttribute('aria-pressed', String(chip.dataset.plannerCategory === category.value)));
        if (clearButton) clearButton.hidden = !filterFields().some(isSet);
    };
    chips().forEach((button) => button.addEventListener('click', () => {
        const category = categoryField();
        category.value = category.value === button.dataset.plannerCategory ? '' : button.dataset.plannerCategory;
        refreshFilters();
        form.requestSubmit();
    }));
    // Filters apply as soon as they change. Typed search text still waits for Enter.
    form?.addEventListener?.('change', (event) => {
        if (!event.target.matches('select:not([data-catalog-switch]), input[type="checkbox"], input[type="number"], input[type="date"], [data-picker-value]')) return;
        refreshFilters();
        form.requestSubmit();
    });
    clearButton?.addEventListener('click', () => {
        filterFields().forEach((field) => { if (field.type === 'checkbox') field.checked = false; else field.value = ''; });
        const where = form.querySelector('[data-picker-text]');
        if (where) where.value = '';
        refreshFilters();
        form.requestSubmit();
    });
    refreshFilters();
    if (filterPanel) {
        document.addEventListener('click', (event) => { if (!filterPanel.contains(event.target)) filterPanel.open = false; });
        filterPanel.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            filterPanel.open = false;
            filterPanel.querySelector('summary').focus();
        });
    }
    root.querySelector?.('[data-trip-selector]')?.addEventListener('change', (event) => event.target.form.requestSubmit());
    root.addEventListener('planner:show-route', () => changeView('route'));
    root.addEventListener('planner:show-map', () => { if (compactMap?.matches) changeView('map'); });
}
