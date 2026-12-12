import { marketBudget } from './marketplace-plus-math.js';
import '../css/marketplace-plus-earnings.css';

const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
const money = cents => usd.format(cents / 100);
const sales = count => count === null ? 'No break-even' : count.toLocaleString('en-US') + (count === 1 ? ' sale' : ' sales');

function setupPlan(panel) {
    const find = selector => panel.querySelector(selector);
    const fields = Object.fromEntries(Array.from(panel.querySelectorAll('[data-field]'), input => [input.dataset.field, input]));
    const pin = find('[data-pin]');
    const saved = find('[data-saved]');
    let prior = null;
    let current = null;

    function update() {
        const invalid = Object.values(fields).find(input => !input.validity.valid);
        find('[data-results]').hidden = Boolean(invalid);
        pin.disabled = Boolean(invalid);
        saved.hidden = !prior;
        saved.textContent = prior ? prior.label + ' · ' + money(prior.net) + ' after costs · ' + sales(prior.even) + ' to break even' : '';
        const note = find('[data-note]');
        if (invalid) {
            note.textContent = invalid.validity.valueMissing
                ? 'Start with your average sale or try the example.'
                : 'Check “' + invalid.labels[0].textContent.trim() + '”. Enter positive amounts or zero, whole sales and up to two decimal places.';
            return;
        }
        const values = Object.fromEntries(Object.entries(fields).map(([key, input]) => [key, Number(input.value)]));
        current = marketBudget(values);
        find('[data-total="even"]').textContent = sales(current.even);
        find('[data-total="net"]').textContent = money(current.net);
        find('[data-total="hourly"]').textContent = current.hourly === null ? '—' : money(current.hourly);
        find('[data-math]').textContent = money(current.revenue) + ' in sales − ' + money(current.variable) +
            ' in selling costs − ' + money(current.fixed) + ' in show costs.';
        note.textContent = current.margin <= 0
            ? 'Each sale costs as much as it brings in or more. Check your price and costs.'
            : 'You keep ' + money(current.margin) + ' per sale toward show costs and earnings.';
        if (prior) {
            const gap = current.net - prior.net;
            saved.textContent += gap ? '. This estimate leaves you ' + money(Math.abs(gap)) +
                (gap > 0 ? ' more.' : ' less.') : '. The estimates are even.';
        }
    }

    function fill(values) {
        for (const [key, input] of Object.entries(fields)) input.value = values[key] ?? '';
        update();
    }
    pin.addEventListener('click', () => {
        prior = { ...current, label: fields.market.value.trim() || 'First estimate' };
        fields.market.value = '';
        pin.textContent = 'Replace comparison with this estimate';
        update();
        fields.market.focus();
    });
    find('[data-example]').addEventListener('click', () => {
        fill({ market: 'Example Saturday market', booth: 75, extra: 25, price: 25, cost: 9, sales: 20, hours: 8 });
    });
    find('[data-reset]').addEventListener('click', () => {
        prior = null;
        pin.textContent = 'Keep this estimate to compare';
        fill({});
    });
    panel.addEventListener('input', update);
    window.addEventListener('pagehide', () => find('[data-reset]').click());
    update();
    panel.hidden = false;
}

document.querySelectorAll('[data-plus-plan]').forEach(setupPlan);
