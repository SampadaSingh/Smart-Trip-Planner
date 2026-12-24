/** The itinerary page adds newly saved choices itself; the button stays as the fallback. True when it is doing so. */
export function initializeItinerarySync(root = document) {
    const form = root.querySelector('form[data-itinerary-sync][data-auto]');
    if (!form) return false;
    const button = form.querySelector('button');
    if (button) button.hidden = true;
    form.requestSubmit();
    return true;
}
