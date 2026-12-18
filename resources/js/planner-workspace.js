export function initializePlannerWorkspace(root) {
    if (!root) return;
    const compactMap = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
        ? window.matchMedia('(max-width: 760px)') : null;
    const changeView = (view) => {
        if (view === 'map' && !compactMap?.matches) view = 'explore';
        root.dataset.view = view;
        root.querySelectorAll('[data-planner-view]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.plannerView === view)));
        root.dispatchEvent(new CustomEvent('planner:resize', { bubbles: true }));
    };
    root.querySelectorAll('[data-planner-view]').forEach((button) => {
        button.addEventListener('click', () => changeView(button.dataset.plannerView));
    });
    root.querySelectorAll('[data-planner-category]').forEach((button) => button.addEventListener('click', () => {
        const form = root.querySelector('[data-place-search]');
        const category = form.elements.category_id || form.elements.category;
        category.value = category.value === button.dataset.plannerCategory ? '' : button.dataset.plannerCategory;
        root.querySelectorAll('[data-planner-category]').forEach((chip) => chip.setAttribute('aria-pressed', String(chip.dataset.plannerCategory === category.value)));
        form.requestSubmit();
    }));
    root.addEventListener('planner:show-route', () => changeView('route'));
    root.addEventListener('planner:show-map', () => { if (compactMap?.matches) changeView('map'); });
    compactMap?.addEventListener('change', () => {
        if (!compactMap.matches && root.dataset.view === 'map') changeView('explore');
    });
}
