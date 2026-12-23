// Trip action menus are native popovers placed with CSS anchor positioning. Browsers without it would
// centre them on screen, so place them beside their button here instead.
export function initializeTripMenus(doc = document, supports = () => globalThis.CSS?.supports('position-area', 'block-end')) {
    if (supports()) return;
    doc.addEventListener('toggle', (event) => {
        const panel = event.target;
        if (event.newState !== 'open' || !panel.classList?.contains('trip-menu__panel')) return;
        const trigger = doc.querySelector(`[popovertarget="${panel.id}"]`).getBoundingClientRect();
        const below = trigger.bottom + panel.offsetHeight <= doc.defaultView.innerHeight;
        panel.style.margin = '0';
        panel.style.top = `${below ? trigger.bottom : Math.max(0, trigger.top - panel.offsetHeight)}px`;
        panel.style.left = `${Math.max(8, trigger.right - panel.offsetWidth)}px`;
    }, true);
}
