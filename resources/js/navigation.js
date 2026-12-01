export function initializeNavigation(root = document) {
    root.querySelectorAll('[data-menu-toggle]').forEach((button) => {
        if (button.dataset.menuReady) return;

        const panel = document.getElementById(button.getAttribute('aria-controls'));
        const menu = button.closest('[data-menu-root]');
        if (!panel || !menu) return;

        button.dataset.menuReady = 'true';
        const desktop = window.matchMedia('(min-width: 64rem)');
        let open = false;

        const render = () => {
            panel.hidden = !desktop.matches && !open;
            button.hidden = desktop.matches;
            button.setAttribute('aria-expanded', String(!desktop.matches && open));
            button.setAttribute('aria-label', `${open ? 'Close' : 'Open'} ${button.dataset.menuLabel}`);
            button.querySelector('[data-menu-text]').textContent = open ? 'Close' : 'Menu';
        };

        button.addEventListener('click', () => { open = !open; render(); });
        menu.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || !open) return;
            open = false;
            render();
            button.focus();
        });
        panel.addEventListener('click', (event) => {
            if (event.target instanceof Element && event.target.closest('a') && !desktop.matches) {
                open = false;
                render();
            }
        });
        document.addEventListener('click', (event) => {
            if (open && event.target instanceof Node && !menu.contains(event.target)) {
                open = false;
                render();
            }
        });
        desktop.addEventListener('change', () => {
            const focusWasInPanel = panel.contains(document.activeElement);
            open = false;
            render();
            if (!desktop.matches && focusWasInPanel) button.focus();
        });
        render();
    });
}
