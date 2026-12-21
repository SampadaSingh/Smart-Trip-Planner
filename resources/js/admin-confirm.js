// State-changing admin forms carry data-confirm="message"; the browser asks before submitting.
export function initializeConfirmForms(root = document, ask = (message) => window.confirm(message)) {
    root.querySelectorAll('form[data-confirm]').forEach((form) => {
        if (form.dataset.confirmReady) return;
        form.dataset.confirmReady = 'true';
        form.addEventListener('submit', (event) => {
            if (!ask(form.dataset.confirm)) event.preventDefault();
        });
    });
}
