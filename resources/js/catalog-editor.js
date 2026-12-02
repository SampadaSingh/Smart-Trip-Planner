function updateRule(row, changed) {
    const flag = (name) => row.querySelector(`[data-interval-flag="${name}"]`);
    if (changed?.checked && changed.dataset.intervalFlag !== 'closes_next_day') {
        flag(changed.dataset.intervalFlag === 'is_closed' ? 'is_all_day' : 'is_closed').checked = false;
    }
    const special = flag('is_closed').checked || flag('is_all_day').checked;
    row.querySelectorAll('[data-interval-time]').forEach((input) => { input.disabled = special; });
    flag('closes_next_day').disabled = special;
}

export function initializeCatalogEditors(root = document) {
    root.querySelectorAll('[data-schedule-editor]').forEach((editor) => {
        editor.querySelectorAll('[data-schedule-rows] [data-schedule-row]').forEach((row) => updateRule(row));
        editor.addEventListener('click', (event) => {
            if (event.target.closest('[data-remove-schedule]')) event.target.closest('[data-schedule-row]').remove();
            if (event.target.closest('[data-add-schedule]')) {
                const index = Number(editor.dataset.nextIndex || 0);
                const template = document.createElement('template');
                template.innerHTML = editor.querySelector('[data-schedule-template]').innerHTML.replaceAll('__INDEX__', String(index));
                editor.querySelector('[data-schedule-rows]').append(template.content.cloneNode(true));
                editor.dataset.nextIndex = index + 1;
            }
        });
        editor.addEventListener('change', (event) => {
            if (event.target.matches('[data-interval-flag]')) updateRule(event.target.closest('[data-schedule-row]'), event.target);
        });
    });
}
