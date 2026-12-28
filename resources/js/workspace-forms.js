export function initializeWorkspaceForms(root = document) {
    // The current password is only needed when the email address changes.
    root.querySelectorAll('[data-email-password]').forEach(field => {
        const email = field.closest('form').querySelector('[data-original-email]');
        const update = () => {
            const changed = email.value.trim().toLowerCase() !== email.dataset.originalEmail.toLowerCase();
            field.hidden = !changed && !field.hasAttribute('data-keep-open');
            if (field.hidden) field.querySelector('input').value = '';
        };
        email.addEventListener('input', update);
        update();
    });

    root.querySelectorAll('.workspace-page form[data-trip-editor]:not([data-guided-form]), .workspace-page form.profile-form:not(.profile-simple)').forEach(form => {
        const sections = [...form.children].filter(child => child.matches('section'));
        if (sections.length < 2) return;
        form.classList.add('workspace-tabbed-form');
        const nav = document.createElement('nav'); nav.className = 'workspace-form-tabs'; nav.setAttribute('aria-label', 'Form sections');
        const buttons = sections.map((section, index) => {
            const button = document.createElement('button'); button.type = 'button';
            button.textContent = section.querySelector('h2, .eyebrow')?.textContent.trim() || `Section ${index + 1}`;
            button.addEventListener('click', () => show(index)); nav.append(button); return button;
        });
        function show(index) {
            sections.forEach((section, i) => { section.hidden = i !== index; });
            buttons.forEach((button, i) => button.setAttribute('aria-pressed', String(i === index)));
        }
        form.prepend(nav);
        form.addEventListener('invalid', event => {
            const index = sections.findIndex(section => section.contains(event.target));
            if (index < 0) return;
            show(index);
            let parent = event.target.parentElement;
            while (parent && parent !== form) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
        }, true);
        const errorSection = sections.findIndex(section => section.querySelector('[aria-invalid="true"], .field-error'));
        show(Math.max(0, errorSection));
    });
}
