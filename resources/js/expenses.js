export function initializeExpenses(root = document) {
    root.querySelectorAll('[data-expense-budget]').forEach((form) => {
        const amounts = JSON.parse(form.dataset.expenseBudget);
        const currency = form.elements.namedItem('currency');
        const amount = form.elements.namedItem('amount');
        currency.addEventListener('change', () => {
            amount.value = amounts[currency.value] ?? '';
        });
    });
}
