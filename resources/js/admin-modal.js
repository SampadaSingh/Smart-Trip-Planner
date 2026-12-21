// Admin modal dialogs.
// - [data-modal-open="id"] opens an inline <dialog data-admin-modal>.
// - [data-modal-url] loads a server fragment (X-Admin-Modal header) into #adminRemoteModal;
//   its href is the full-page fallback when JavaScript is unavailable.
// - form[data-modal-form] inside a modal submits with fetch. Laravel validation errors (422)
//   are shown beside their fields; a redirect means success and the page reloads in place,
//   keeping search, filter and pagination state and showing the flashed success message.
import { askConfirmation, initializeConfirmForms } from './admin-confirm.js';

const SIZES = ['admin-modal-sm', 'admin-modal-md', 'admin-modal-lg'];

/** Laravel error key (tags.0.weight) to form field name (tags[0][weight]). */
export function fieldNameFor(key) {
    const [first, ...rest] = String(key).split('.');
    return first + rest.map((part) => `[${part}]`).join('');
}

/** Splits a 422 payload into errors that match a form field and errors that do not. */
export function partitionErrors(errors, hasField) {
    const matched = {};
    const unmatched = [];
    Object.entries(errors ?? {}).forEach(([key, messages]) => {
        const list = Array.isArray(messages) ? messages : [messages];
        if (hasField(fieldNameFor(key))) matched[fieldNameFor(key)] = list[0];
        else unmatched.push(...list);
    });
    return { matched, unmatched };
}

export function initializeAdminModals(doc = document) {
    if (!doc.body || doc.body.dataset.adminModalsReady) return;
    doc.body.dataset.adminModalsReady = 'true';

    const remote = doc.getElementById('adminRemoteModal');
    let loadController = null;

    const isDirty = (dialog) => dialog.dataset.dirty === 'true';

    const resetInline = (dialog) => {
        if (dialog === remote) return;
        dialog.querySelectorAll('form[data-modal-form]').forEach((form) => { form.reset(); clearErrors(form); });
    };

    const close = (dialog) => {
        dialog.dataset.dirty = '';
        if (dialog.open) dialog.close();
        resetInline(dialog);
        if (dialog === remote) {
            loadController?.abort();
            dialog.querySelector('[data-modal-content]').replaceChildren();
        }
        const trigger = dialog._trigger;
        if (trigger instanceof HTMLElement && trigger.isConnected) trigger.focus();
    };

    // Unsaved edits are kept until the administrator explicitly discards them.
    const requestClose = async (dialog) => {
        if (isDirty(dialog) && !(await askConfirmation('You have unsaved changes in this form. Close it and discard them?', { title: 'Discard changes?', confirmLabel: 'Discard changes' }))) return;
        close(dialog);
    };

    const focusFirst = (dialog) => {
        const target = dialog.querySelector('.admin-modal-content input:not([type=hidden]):not([disabled]), .admin-modal-content select, .admin-modal-content textarea')
            || dialog.querySelector('[data-modal-close]');
        target?.focus();
    };

    const open = (dialog, trigger) => {
        if (!dialog || typeof dialog.showModal !== 'function') return false;
        if (!dialog.open) dialog._trigger = trigger ?? doc.activeElement;
        dialog.dataset.dirty = '';
        if (!dialog.open) dialog.showModal();
        focusFirst(dialog);
        return true;
    };

    const openRemote = async (url, trigger) => {
        if (!remote || typeof remote.showModal !== 'function') return false;
        const content = remote.querySelector('[data-modal-content]');
        const heading = remote.querySelector('[data-modal-heading]');
        remote.classList.remove(...SIZES);
        remote.classList.add(`admin-modal-${trigger?.dataset.modalSize || 'md'}`);
        heading.textContent = trigger?.dataset.modalTitle || 'Loading';
        content.innerHTML = '<div class="admin-modal-loading" role="status"><span class="admin-spinner"></span>Loading…</div>';
        open(remote, remote.open ? remote._trigger : trigger);

        loadController?.abort();
        loadController = new AbortController();
        try {
            const response = await fetch(url, {
                headers: { 'X-Admin-Modal': '1', 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
                signal: loadController.signal,
            });
            if (response.status === 401 || response.status === 419) throw new Error('Your session has expired. Reload the page and sign in again.');
            if (response.status === 403) throw new Error('You are not allowed to open this record.');
            if (!response.ok) throw new Error('This record could not be loaded. Try again.');
            content.innerHTML = await response.text();
            const title = content.querySelector('[data-fragment-title]');
            if (title) { heading.textContent = title.textContent; title.remove(); }
            initializeConfirmForms(content);
            focusFirst(remote);
        } catch (error) {
            if (error.name === 'AbortError') return true;
            content.innerHTML = '';
            heading.textContent = 'Unable to open';
            const message = doc.createElement('div');
            message.className = 'admin-modal-body';
            message.innerHTML = '<p class="admin-alert admin-alert-error" role="alert"></p>';
            message.firstElementChild.textContent = error.message;
            content.append(message);
        }
        return true;
    };

    doc.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const remoteTrigger = target.closest('[data-modal-url]');
        if (remoteTrigger && remote && !event.ctrlKey && !event.metaKey && !event.shiftKey && event.button === 0) {
            event.preventDefault();
            // From a view modal to its edit form the remote dialog stays open and swaps content.
            const dialog = remoteTrigger.closest('dialog[data-admin-modal]');
            if (dialog && dialog !== remote) close(dialog);
            openRemote(remoteTrigger.dataset.modalUrl || remoteTrigger.getAttribute('href'), remoteTrigger);
            return;
        }

        const inlineTrigger = target.closest('[data-modal-open]');
        if (inlineTrigger) {
            event.preventDefault();
            open(doc.getElementById(inlineTrigger.dataset.modalOpen), inlineTrigger);
            return;
        }

        const closer = target.closest('[data-modal-close]');
        if (closer) {
            const dialog = closer.closest('dialog[data-admin-modal]');
            if (dialog) { event.preventDefault(); requestClose(dialog); }
            return;
        }

        // A click on the dialog element itself is a click on its backdrop.
        if (target.matches('dialog[data-admin-modal]')) requestClose(target);
    });

    // Escape first closes an open destination suggestion list; only the next Escape closes the dialog.
    doc.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !(event.target instanceof Element)) return;
        const list = event.target.closest('[data-destination-picker]')?.querySelector('[data-picker-list]');
        const dialog = event.target.closest('dialog[data-admin-modal]');
        if (list && !list.hidden && dialog) {
            dialog.dataset.pickerEscape = 'true';
            setTimeout(() => { delete dialog.dataset.pickerEscape; });
        }
    }, true);

    doc.querySelectorAll('dialog[data-admin-modal]').forEach((dialog) => {
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            if (dialog.dataset.pickerEscape) return;
            requestClose(dialog);
        });
    });

    const markDirty = (event) => {
        if (!(event.target instanceof Element) || !event.target.closest('form[data-modal-form]')) return;
        const dialog = event.target.closest('dialog[data-admin-modal]');
        if (dialog) dialog.dataset.dirty = 'true';
    };
    doc.addEventListener('input', markDirty);
    doc.addEventListener('change', markDirty);

    doc.addEventListener('submit', (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target : null;
        if (!form?.matches('[data-modal-form]') || !form.closest('dialog[data-admin-modal]')) return;
        event.preventDefault();
        submitModalForm(form, doc);
    });
}

function clearErrors(form) {
    form.querySelectorAll('.admin-field-error[data-client]').forEach((node) => node.remove());
    form.querySelectorAll('[aria-invalid="true"]').forEach((node) => node.removeAttribute('aria-invalid'));
    form.querySelector('[data-form-alert]')?.remove();
}

function showFormAlert(form, title, messages = []) {
    const alert = document.createElement('div');
    alert.className = 'admin-alert admin-alert-error';
    alert.setAttribute('role', 'alert');
    alert.dataset.formAlert = 'true';
    const body = document.createElement('div');
    const strong = document.createElement('strong');
    strong.textContent = title;
    body.append(strong);
    if (messages.length) {
        const list = document.createElement('ul');
        messages.forEach((message) => { const item = document.createElement('li'); item.textContent = message; list.append(item); });
        body.append(list);
    }
    alert.append(body);
    (form.querySelector('.admin-modal-body') ?? form).prepend(alert);
    alert.scrollIntoView({ block: 'nearest' });
}

function showErrors(form, payload) {
    const fields = (name) => form.querySelector(`[name="${CSS.escape(name)}"], [name="${CSS.escape(name)}[]"]`);
    const { matched, unmatched } = partitionErrors(payload?.errors, (name) => Boolean(fields(name)));
    let first = null;
    Object.entries(matched).forEach(([name, message]) => {
        const field = fields(name);
        const container = field.closest('.admin-field') ?? field.parentElement;
        const visible = field.type === 'hidden' ? container.querySelector('input:not([type=hidden]), select, textarea') ?? field : field;
        visible.setAttribute('aria-invalid', 'true');
        const note = document.createElement('p');
        note.className = 'admin-field-error';
        note.dataset.client = 'true';
        note.textContent = message;
        container.append(note);
        first ??= visible;
    });
    showFormAlert(form, Object.keys(matched).length ? 'Please correct the highlighted fields.' : (payload?.message || 'The form could not be saved.'), unmatched);
    // A field inside a collapsed section is revealed before it receives focus.
    const section = first?.closest('details');
    if (section) section.open = true;
    first?.focus();
}

async function submitModalForm(form, doc) {
    if (form.dataset.submitting === 'true') return;
    clearErrors(form);
    if (typeof form.reportValidity === 'function' && !form.reportValidity()) return;

    const button = form.querySelector('[type="submit"]');
    form.dataset.submitting = 'true';
    form.setAttribute('aria-busy', 'true');
    if (button) { button.disabled = true; button.textContent = 'Saving…'; }
    let reloading = false;

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            redirect: 'manual',
        });
        if (response.type === 'opaqueredirect' || response.ok) {
            reloading = true;
            const dialog = form.closest('dialog[data-admin-modal]');
            if (dialog) dialog.dataset.dirty = '';
            doc.defaultView.location.reload();
            return;
        }
        if (response.status === 422) showErrors(form, await response.json());
        else if (response.status === 419) showFormAlert(form, 'Your session has expired. Copy any unsaved text, reload the page and try again.');
        else if (response.status === 403) showFormAlert(form, 'You are not allowed to make this change.');
        else if (response.status === 429) showFormAlert(form, 'Too many changes in a short time. Wait a minute and try again.');
        else showFormAlert(form, 'The change could not be saved. Try again.');
    } catch {
        showFormAlert(form, 'The server could not be reached. Check your connection and try again.');
    } finally {
        if (!reloading) {
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
            if (button) { button.disabled = false; button.textContent = button.dataset.submitLabel || 'Save'; }
        }
    }
}

// Profile menu closes on outside click or Escape; the success toast can be dismissed.
export function initializeAdminShell(doc = document) {
    const menu = doc.querySelector('[data-profile-menu]');
    if (menu && !menu.dataset.ready) {
        menu.dataset.ready = 'true';
        doc.addEventListener('click', (event) => { if (menu.open && !menu.contains(event.target)) menu.open = false; });
        menu.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); }
        });
    }
    doc.querySelectorAll('[data-admin-toast]').forEach((toast) => {
        const dismiss = () => toast.remove();
        toast.querySelector('[data-toast-close]')?.addEventListener('click', dismiss);
        setTimeout(dismiss, 6000);
    });
}
