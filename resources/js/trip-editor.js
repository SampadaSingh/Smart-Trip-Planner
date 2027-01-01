export function initializeTripEditors() {
    document.querySelectorAll('[data-trip-editor]').forEach((editor) => {
        const planningMode = editor.querySelector('[data-edit-planning-mode]');
        const syncPlanningMode = () => {
            editor.querySelector('[data-edit-primary-value]').value = planningMode.value;
            editor.querySelectorAll('[data-edit-other-mode]').forEach(input => { input.disabled = input.value === planningMode.value; });
        };
        planningMode?.addEventListener('change', syncPlanningMode);
        if (planningMode) syncPlanningMode();
        const reindex = () => editor.querySelectorAll('[data-editor-list]').forEach((list) => {
            Array.from(list.querySelectorAll('[data-editor-row]')).forEach((row, i, rows) => {
                row.querySelectorAll('[name]').forEach((input) => { input.name = input.name.replace(/\[\d+\]/, `[${i}]`); });
                const up = row.querySelector('[data-editor-up]'); if (up) up.disabled = i === 0;
                const down = row.querySelector('[data-editor-down]'); if (down) down.disabled = i === rows.length - 1;
            });
        });
        editor.addEventListener('click', (event) => {
            const button = event.target.closest('button'); if (!button) return;
            const row = button.closest('[data-editor-row]');
            if (button.hasAttribute('data-editor-remove')) row.remove();
            if (button.hasAttribute('data-editor-up') && row.previousElementSibling) row.previousElementSibling.before(row);
            if (button.hasAttribute('data-editor-down') && row.nextElementSibling) row.nextElementSibling.after(row);
            if (button.dataset.editorAdd) {
                const name = button.dataset.editorAdd;
                editor.querySelector(`[data-editor-list="${name}"]`).append(editor.querySelector(`[data-editor-template="${name}"]`).content.cloneNode(true));
            }
            reindex();
        });
        editor.addEventListener('change', (event) => {
            if (event.target.name?.endsWith('[preference_type]')) {
                const selection = event.target.closest('[data-editor-row]').querySelector('[name$="[is_selected]"]');
                if (event.target.value === 'excluded') selection.value = '0';
                if (event.target.value === 'must_visit') selection.value = '1';
            }
            const tag = event.target.closest('[data-editor-row]')?.querySelector('[data-stop-tag]');
            if (tag) {
                const priority = tag.closest('[data-editor-row]').querySelector('[name$="[preference_type]"]');
                const selected = tag.closest('[data-editor-row]').querySelector('[name$="[is_selected]"]').value === '1';
                tag.textContent = selected || priority.value === 'excluded' ? priority.selectedOptions[0].textContent : 'Preference only';
                tag.classList.toggle('is-on', selected && priority.value === 'must_visit');
            }
        });
        reindex();
    });
}
