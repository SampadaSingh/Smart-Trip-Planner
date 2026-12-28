/** "NPR 3,000 ÷ 3 people = NPR 1,000 each", using the same whole-unit split as the server. */
export function splitPreview(amount, currency, digits, people) {
    if (!/^\d{1,9}(\.\d{1,2})?$/.test(amount) || people < 1) return '';
    const factor = 10 ** digits;
    const minor = Math.round(Number(amount) * factor);
    if (minor <= 0 || Math.abs(Number(amount) * factor - minor) > 1e-6) return '';

    const format = (value) => value.toLocaleString('en-US', { minimumFractionDigits: Number.isInteger(value) ? 0 : digits, maximumFractionDigits: digits });
    const base = Math.floor(minor / people);
    const share = minor % people ? `${format(base / factor)}–${format((base + 1) / factor)}` : format(base / factor);

    return `${currency} ${format(minor / factor)} ÷ ${people} ${people === 1 ? 'person' : 'people'} = ${currency} ${share} each`;
}

export function initializeExpenses(root = document) {
    root.querySelectorAll('[data-expense-budget]').forEach((form) => {
        const amounts = JSON.parse(form.dataset.expenseBudget);
        const currency = form.elements.namedItem('currency');
        const amount = form.elements.namedItem('amount');
        currency.addEventListener('change', () => {
            amount.value = amounts[currency.value] ?? '';
        });
    });

    root.querySelectorAll('[data-expense-split]').forEach((form) => {
        const digits = JSON.parse(form.dataset.expenseSplit);
        const output = form.querySelector('[data-split-preview]');
        const update = () => {
            const currency = form.elements.namedItem('currency').value;
            const people = form.querySelectorAll('[name="split_members[]"]:checked').length;
            output.textContent = splitPreview(form.elements.namedItem('amount').value, currency, digits[currency] ?? 2, people);
        };
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();
    });

    root.querySelectorAll('[data-dialog-open]').forEach((button) => {
        const dialog = root.getElementById(button.dataset.dialogOpen);
        button.addEventListener('click', () => dialog.showModal());
    });

    root.querySelectorAll('dialog[data-open], dialog#expense-dialog').forEach((dialog) => {
        dialog.querySelectorAll('[data-dialog-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
        // Closing the edit form leaves the edit address, so a reload does not reopen it.
        if (dialog.dataset.closeUrl) dialog.addEventListener('close', () => window.location.assign(dialog.dataset.closeUrl));
        if (dialog.hasAttribute('data-open')) dialog.showModal();
    });
}
