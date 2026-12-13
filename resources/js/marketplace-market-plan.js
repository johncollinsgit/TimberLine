import '../css/marketplace-market-plan.css';

const plan = document.querySelector('[data-market-plan]');
const filter = plan?.querySelector('[data-plan-filter]');
if (filter) {
    const search = filter.querySelector('[data-plan-search]');
    const only = filter.querySelector('[data-plan-only]');
    const count = plan.querySelector('[data-plan-count]');
    const rows = [...plan.querySelectorAll('[data-plan-date]')].map(row => ({
        row, choice: row.querySelector('input[type=checkbox]'),
        text: (row.closest('[data-plan-month]').querySelector('h2').textContent + ' ' + row.textContent)
            .toLowerCase().replace(/\s+/g, ' '),
    }));
    function update() {
        const terms = search.value.toLowerCase().trim().split(/\s+/);
        const chosen = only.getAttribute('aria-pressed') === 'true';
        let selected = 0;
        let shown = 0;
        for (const {row, choice, text} of rows) {
            if (choice.checked && !choice.disabled) selected++;
            row.hidden = (chosen && !choice.checked) || !terms.every(term => text.includes(term));
            if (!row.hidden) shown++;
        }
        for (const month of plan.querySelectorAll('[data-plan-month]')) {
            month.hidden = !month.querySelector('[data-plan-date]:not([hidden])');
        }
        plan.querySelector('[data-plan-none]').hidden = shown > 0;
        if (count) count.textContent = selected + ' selected';
    }
    only.addEventListener('click', () => {
        only.setAttribute('aria-pressed', String(only.getAttribute('aria-pressed') !== 'true'));
        update();
    });
    plan.querySelector('[data-plan-reset]').addEventListener('click', () => {
        search.value = '';
        only.setAttribute('aria-pressed', 'false');
        update();
        search.focus();
    });
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter') event.preventDefault();
    });
    plan.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    filter.hidden = false;
    update();
}
