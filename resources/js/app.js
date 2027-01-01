import { initializeTripEditors } from './trip-editor';
import { initializeFreshOnReturn } from './fresh-on-return.js';
import { initializeItinerarySync } from './itinerary-sync.js';
import { initializeGeneration } from './generation-modal.js';
import { initializeCatalogEditors } from './catalog-editor';
import { initializeNavigation } from './navigation';
import { initializePlannerWorkspace } from './planner-workspace';
import { initializeTripLocations } from './trip-locations.js';
import { initializeGuidedTrip } from './guided-trip.js';
import { initializeDestinationPickers } from './destination-picker.js';
import { initializeWorkspaceCalendar } from './workspace-calendar.js';
import { initializeWorkspaceForms } from './workspace-forms.js';
import { initializeExpenses } from './expenses.js';
import { initializeTripMenus } from './trip-menu.js';
import { initializeDetailPage } from './detail-page.js';
import { initializeMonthFilter, initializeRowDetails, initializeSectionTabs } from './sections.js';
import { initializePhotos } from './photos.js';
import { initializeConfirmForms } from './admin-confirm.js';
import { initializeAdminModals, initializeAdminShell } from './admin-modal.js';

initializePhotos();
initializeNavigation();
initializeFreshOnReturn();
const updatingItinerary = initializeItinerarySync();
document.addEventListener('change', event => { if (event.target.matches?.('[data-auto-submit]')) event.target.form.requestSubmit(); });
initializeWorkspaceCalendar();
initializeWorkspaceForms();
initializeExpenses();
initializeConfirmForms();
initializeTripMenus();
initializeDetailPage();
if (document.body.classList.contains('admin-page')) {
    initializeAdminModals();
    initializeAdminShell();
}
initializeDestinationPickers();
initializeTripEditors();
initializeSectionTabs();
initializeRowDetails();
initializeMonthFilter();
initializeTripLocations();
initializeGuidedTrip();
initializeCatalogEditors();
initializePlannerWorkspace(document.querySelector('[data-planner-workspace]'));

// A page about to be replaced loads no map: its route requests would use up the next page's status message.
if (!updatingItinerary && document.querySelector('[data-map-root]')) {
    import('./maps/map-manager').then(({ initializeMaps }) => initializeMaps()).catch(() => {
        document.querySelectorAll('[data-map-notice]').forEach((notice) => { notice.textContent = 'The map could not be loaded. Use the place list to continue exploring.'; });
    });
}
if (document.querySelector('[data-import-run]')) {
    import('./maps/import-status').then(({ initializeImportStatus }) => initializeImportStatus());
}
initializeGeneration();

// Home page trip form: the return date cannot be before the departure date.
const tripStart = document.querySelector('[data-trip-start]');
const tripEnd = document.querySelector('[data-trip-end]');
tripStart?.addEventListener('change', () => {
    tripEnd.min = tripStart.value || tripStart.min;
    if (tripEnd.value && tripEnd.value < tripEnd.min) tripEnd.value = '';
});

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const button = target?.closest('[data-password-toggle]');

    if (!button) {
        return;
    }

    const input = document.getElementById(button.dataset.passwordToggle);

    if (!(input instanceof HTMLInputElement)) {
        return;
    }

    const isVisible = input.type === 'text';
    input.type = isVisible ? 'password' : 'text';
    button.textContent = isVisible ? 'Show' : 'Hide';
    button.setAttribute('aria-pressed', String(!isVisible));
    button.setAttribute('aria-label', `${isVisible ? 'Show' : 'Hide'} ${input.labels?.[0]?.textContent?.trim() || 'password'}`);
});
