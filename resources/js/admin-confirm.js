// State-changing forms (admin pages and trip actions) carry data-confirm="message" (and optionally data-confirm-label).
// `ask` may answer synchronously (true/false) or with a Promise from the styled confirmation dialog.
export function initializeConfirmForms(root = document, ask = askConfirmation) {
    root.querySelectorAll('form[data-confirm]').forEach((form) => {
        if (form.dataset.confirmReady) return;
        form.dataset.confirmReady = 'true';
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === 'true') {
                delete form.dataset.confirmed;
                return;
            }
            const answer = ask(form.dataset.confirm, { confirmLabel: form.dataset.confirmLabel, title: form.dataset.confirmTitle });
            if (answer === true) return;
            event.preventDefault();
            if (answer === false || typeof answer?.then !== 'function') return;
            answer.then((confirmed) => {
                if (!confirmed) return;
                form.dataset.confirmed = 'true';
                if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit();
            });
        });
    });
}

// Opens the shared #adminConfirmDialog; falls back to window.confirm where <dialog> is unavailable.
export function askConfirmation(message, { title = 'Please confirm', confirmLabel = 'Confirm', doc = document } = {}) {
    const dialog = doc.querySelector('[data-confirm-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return Promise.resolve(window.confirm(message));
    }

    dialog.querySelector('[data-confirm-title]').textContent = title;
    dialog.querySelector('[data-confirm-message]').textContent = message;
    const accept = dialog.querySelector('[data-confirm-accept]');
    const cancel = dialog.querySelector('[data-confirm-cancel]');
    accept.textContent = confirmLabel || 'Confirm';
    let returnFocus = doc.activeElement;
    // Opening the dialog closes a menu popover, so go back to the button that opened that menu.
    const menu = returnFocus?.closest?.('[popover]');
    if (menu) returnFocus = doc.querySelector(`[popovertarget="${menu.id}"]`) ?? returnFocus;

    return new Promise((resolve) => {
        const finish = (result) => {
            accept.removeEventListener('click', onAccept);
            cancel.removeEventListener('click', onCancel);
            dialog.removeEventListener('cancel', onEscape);
            dialog.removeEventListener('click', onBackdrop);
            if (dialog.open) dialog.close();
            if (returnFocus instanceof HTMLElement) returnFocus.focus();
            resolve(result);
        };
        const onAccept = () => finish(true);
        const onCancel = () => finish(false);
        const onEscape = (event) => { event.preventDefault(); finish(false); };
        const onBackdrop = (event) => { if (event.target === dialog) finish(false); };

        accept.addEventListener('click', onAccept);
        cancel.addEventListener('click', onCancel);
        dialog.addEventListener('cancel', onEscape);
        dialog.addEventListener('click', onBackdrop);
        dialog.showModal();
        cancel.focus();
    });
}
