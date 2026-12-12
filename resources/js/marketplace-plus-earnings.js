import { marketBudget } from './marketplace-plus-math.js';
import '../css/marketplace-plus-earnings.css';

const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
const money = cents => usd.format(cents / 100).replace(/\.00$/, '');
const saleCount = n => n.toLocaleString('en-US') + (n === 1 ? ' sale' : ' sales');
const settings = [
    ['price', 'Average sale', [10, 15, 25, 40], 1, 25],
    ['cost', 'Cost per sale', [3, 5, 9, 12], 1, 9],
    ['booth', 'Booth fee', [25, 50, 75, 100], 5, 75],
    ['extra', 'Travel & help', [0, 10, 25, 50], 5, 25],
    ['hours', 'Hours worked', [4, 6, 8, 10], 0.5, 8],
];

function setupPlan(panel) {
    const find = selector => panel.querySelector(selector);
    const bulbs = [...panel.querySelectorAll('.plan-bulb')];
    const pinned = find('[data-saved]');
    const pin = find('[data-pin]');
    const settingsBox = find('[data-choices]');
    const counter = find('[data-field="sales"]');
    const numbers = { sales: counter };
    const taps = [];
    let comparison = null;
    let result;
    let covered = false;

    for (const [name, label, amounts, step] of settings) {
        const hours = name === 'hours';
        const row = document.createElement('div');
        row.className = 'plan-row';
        // Labels and presets are fixed by the worksheet. No customer data enters the markup.
        row.innerHTML = '<label>' + label + '<span>' + (hours ? '' : '$') +
            '<input data-field="' + name + '" aria-label="' + label + (hours ? '' : ' in dollars') +
            '" type="number" min="' + (name === 'price' ? '0.01' : '0') +
            '" max="99999" step="0.01" inputmode="decimal" required>' + (hours ? ' h' : '') + '</span></label>' +
            '<div role="group" aria-label="' + label + '"><button type="button" data-step="-' + step +
            '" aria-label="Decrease ' + label + '">−</button>' +
            amounts.map(amount => '<button type="button" data-choice="' + amount + '">' +
                (hours ? amount + 'h' : '$' + amount) + '</button>').join('') +
            '<button type="button" data-step="' + step + '" aria-label="Increase ' + label + '">+</button></div>';
        const input = row.querySelector('input');
        numbers[name] = input;
        row.addEventListener('click', event => {
            const key = event.target.closest('button');
            if (!key) return;
            if (key.hasAttribute('data-step')) {
                const next = (input.valueAsNumber || 0) + Number(key.dataset.step);
                input.value = Math.min(Number(input.max), Math.max(Number(input.min), Math.round(next * 100) / 100));
            } else {
                input.value = key.dataset.choice;
            }
            update();
        });
        settingsBox.append(row);
    }

    function update(celebrate = false) {
        const values = Object.fromEntries(Object.entries(numbers).map(([key, el]) => [key, el.valueAsNumber]));
        const invalid = Object.values(numbers).find(el => !el.validity.valid);
        const note = find('[data-note]');
        const net = find('[data-total="net"]');
        const setLights = ratio => {
            find('.plan-progress span').style.width = Math.round(ratio * 100) + '%';
            bulbs.forEach((lamp, index) => lamp.classList.toggle('is-lit', index < Math.floor(ratio * bulbs.length)));
        };
        for (const [name, input] of Object.entries(numbers)) {
            const row = input.closest('.plan-row');
            row?.querySelectorAll('[data-choice]').forEach(key => {
                key.setAttribute('aria-pressed', String(Number(key.dataset.choice) === values[name]));
            });
            input.style.width = Math.max(2, input.value.length + 0.6) + 'ch';
        }
        find('[data-undo]').disabled = taps.length === 0;
        find('[data-unit]').textContent = values.sales === 1 ? 'sale' : 'sales';
        panel.querySelectorAll('[data-add]').forEach(key => {
            key.disabled = !!invalid || values.sales + Number(key.dataset.add) > Number(counter.max);
        });
        pin.disabled = !!invalid;
        find('[data-results]').hidden = !!invalid;
        pinned.hidden = !comparison || !!invalid;
        if (invalid) {
            net.textContent = '—';
            note.textContent = 'Check ' + invalid.getAttribute('aria-label').toLowerCase() + '. ' +
                (invalid === counter ? 'Use a whole number from 0 to 99,999.' : 'Use up to two decimal places, from ' + invalid.min + ' to 99,999.');
            setLights(0);
            panel.classList.remove('is-covered');
            return;
        }
        result = marketBudget(values);
        const { even, fixed, variable, margin, revenue, hourly } = result;
        const successful = result.net >= 0 && margin > 0;
        const gap = even - values.sales;
        setLights(margin <= 0 ? 0 : successful ? 1 : values.sales / even);
        net.textContent = money(result.net);
        note.textContent = margin <= 0 ? 'Your price needs to exceed your cost per sale.'
            : !successful ? saleCount(gap) + (gap === 1 ? ' to go!' : ' to break even')
            : even === 0 && !values.sales ? 'No fixed costs. Start selling!'
            : result.net === 0 ? 'You broke even!' : 'Booth covered! ' + money(margin) + ' per sale from here.';
        panel.classList.toggle('is-covered', successful);
        if (!covered && successful && celebrate) {
            const scene = find('.plan-scene');
            scene.classList.remove('plan-win');
            void scene.offsetWidth;
            scene.classList.add('plan-win');
        }
        covered = successful;
        find('[data-total="even"]').textContent = even === null ? 'Out of reach' : saleCount(even);
        find('[data-total="hourly"]').textContent = hourly === null ? '—' : money(hourly);
        find('[data-math]').textContent = money(revenue) + ' in sales − ' + money(variable) +
            ' in costs − ' + money(fixed) + ' for the show';
        if (comparison) {
            const difference = result.net - comparison.net;
            pinned.textContent = 'First market · ' + money(comparison.net) + ' after costs at ' + saleCount(comparison.sales) +
                '. ' + (difference ? 'This one leaves you ' + money(Math.abs(difference)) +
                    (difference > 0 ? ' more.' : ' less.') : 'Now change a price or fee to compare.');
        }
    }

    panel.querySelectorAll('[data-add]').forEach(button => {
        button.addEventListener('click', () => {
            taps.push(counter.value);
            counter.value = counter.valueAsNumber + Number(button.dataset.add);
            update(true);
        });
    });
    find('[data-undo]').addEventListener('click', () => {
        if (taps.length) counter.value = taps.pop();
        update();
    });
    find('[data-reset]').addEventListener('click', () => {
        taps.length = 0;
        counter.value = 0;
        update();
    });
    pin.addEventListener('click', () => {
        comparison = comparison ? null : { ...result, sales: counter.valueAsNumber };
        pin.textContent = comparison ? 'End comparison' : 'Compare markets';
        update();
    });
    function example() {
        taps.length = 0;
        comparison = null;
        pin.textContent = 'Compare markets';
        for (const [name, , , , amount] of settings) numbers[name].value = amount;
        counter.value = 0;
        update();
    }
    find('[data-example]').addEventListener('click', example);
    panel.addEventListener('input', event => {
        if (event.target === counter) taps.length = 0;
        update();
    });
    panel.addEventListener('focusin', event => {
        if (event.target.matches('input')) event.target.select();
    });
    window.addEventListener('pagehide', example);
    example();
    panel.hidden = false;
}

document.querySelectorAll('[data-plus-plan]').forEach(setupPlan);
