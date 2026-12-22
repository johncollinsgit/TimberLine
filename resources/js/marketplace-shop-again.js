import '../css/marketplace-shop-again.css';
import './marketplace-pickup-clock.js';
import {mountRepeatDraft} from './marketplace-repeat-review.js';

const money = new Intl.NumberFormat('en-US', {style:'currency', currency:'USD'});
const form = document.querySelector('[data-shop-again]');
const submit = form?.querySelector('[data-add-again]');

if (submit) {
    const cards = form.querySelectorAll('[data-repeat-item]');
    const update = () => {
        let expired = 0, quantity = 0, subtotal = 0, invalid = '', needsDelivery = false;
        for (const card of cards) {
            const include = card.querySelector('[data-include]');
            const active = !include || include.checked;
            const choices = card.querySelector('fieldset');
            const moveFocus = card.contains(document.activeElement);
            choices.disabled = !active;
            for (const clock of choices.querySelectorAll('[data-pickup-clock][data-closed]')) {
                const row = clock.closest('.repeat-choice');
                const radio = row.querySelector('input[type=radio]');
                radio.checked = false;
                radio.disabled = true;
                row.querySelector('input[type=hidden]').disabled = true;
                const agreement = row.querySelector('[data-agree]');
                if (agreement) agreement.checked = false;
            }
            // Disable the whole line, including a single item's hidden include marker.
            // Another method always requires the shopper's own choice.
            const closed = card.querySelector('.repeat-expired');
            if (closed && !choices.querySelector('input[type=radio]:not([disabled])')) {
                expired++;
                if (closed.hidden) {
                    closed.hidden = false;
                    card.querySelectorAll('input').forEach(field => { field.disabled = true; });
                    card.querySelector('[data-available]').textContent = 'Pickup closed. Item excluded.';
                    if (moveFocus) closed.querySelector('a').focus({preventScroll:true});
                }
                choices.disabled = true;
                continue;
            }
            const option = card.querySelector('input[type=radio]:checked');
            const units = card.querySelector('[data-quantity]');
            units.disabled = !active;
            units.max = option?.dataset.limit || 99;
            const maximum = Number(units.max);
            const count = Number(units.value);
            const limit = card.querySelector('[data-available]');
            let message = '';
            if (active && !option) {
                message = choices.querySelector('[data-pickup-clock][data-closed]')
                    ? 'Pickup has closed. Choose another delivery option.' : 'Choose a new delivery option.';
            } else if (active && count > maximum) {
                message = 'Only ' + maximum + ' available here.';
            }
            if (limit.textContent !== message) limit.textContent = message;
            for (const terms of card.querySelectorAll('[data-agree]')) {
                const selected = active && option?.value === terms.dataset.agree;
                terms.required = selected;
                terms.disabled = !selected;
            }
            if (!active) continue;
            if (!option) needsDelivery = true;
            if (!units.validity.valid) {
                invalid = 'Check quantity';
                continue;
            }
            quantity += count;
            subtotal += count * Number(card.dataset.repeatItem);
        }
        submit.closest('.repeat-summary').hidden = expired === cards.length;
        const action = expired && quantity ? 'Add remaining items' : 'Add to bag';
        if (submit.textContent !== action) submit.textContent = action;
        submit.disabled = needsDelivery || Boolean(invalid) || quantity === 0;
        form.querySelector('[data-subtotal]').textContent = invalid ? '' : money.format(subtotal / 100);
        form.querySelector('[data-units]').textContent = invalid || quantity + (quantity === 1 ? ' item' : ' items');
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    // The shared clock handles background tabs and server time. Never choose a replacement for the buyer.
    new MutationObserver(update).observe(form, {subtree:true, attributeFilter:['data-closed']});
    window.addEventListener('pageshow', event => {
        if (event.persisted) location.reload();
        else update();
    });
    mountRepeatDraft(form, cards);
    update();
} else if (form) {
    mountRepeatDraft(form, []);
}
