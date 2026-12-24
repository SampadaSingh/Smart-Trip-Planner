/**
 * Back and forward can restore a page exactly as it was left: an old revision in its forms, or a progress
 * check that has stopped. Trip and itinerary pages are reloaded instead, unless they hold unsaved edits.
 */
export function initializeFreshOnReturn(page = window, root = document) {
    page.addEventListener('pageshow', (event) => {
        if (event.persisted && root.querySelector('[data-fresh-on-return]') && !root.querySelector('[data-unsaved]')) {
            page.location.reload();
        }
    });
}
