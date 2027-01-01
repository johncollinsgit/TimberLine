const dollars = new Intl.NumberFormat('en-US', {style:'currency', currency:'USD',maximumFractionDigits:0});
const money = n => dollars.format(n);
export const spread = (low, high) => money(low) + (low !== high ? '–' + money(high) : '');

export function tripSettings(root, update, prior = {}) {
    const rates = {}, fields = root.querySelectorAll('[data-rate]');
    for (const input of fields) {
        const name = input.dataset.rate;
        input.value = prior[name] ?? input.defaultValue;
        rates[name] = Number(input.value);
        input.oninput = () => {
            if (input.value === '' || !input.validity.valid) return;
            rates[name] = Number(input.value);
            update();
        };
        input.onchange = () => {input.value = rates[name];};
    }

    function estimate(item, day) {
        const days = day.days ?? 1 + Math.round((Date.parse(day.end) - Date.parse(day.start)) / 86400000);
        const miles = day.miles ?? Number(item.card.dataset.miles);
        const nights = day.nights ?? (miles >= 100 ? days : 0);
        const trips = Math.max(1, days - nights);
        const hotel = Math.round(nights * rates.hotel);
        const fuel = Math.round((trips * 2 * miles * rates.fuel) / rates.mpg);
        const units = item.card.hasAttribute('data-daily') ? days : 1;
        const rent = (item.booth[0] ?? 0) * units, maxRent = (item.booth.at(-1) ?? 0) * units;
        const low = fuel + hotel + rent, high = fuel + hotel + maxRent;
        return {miles, nights, trips, fuel, hotel, low, high, rent, maxRent, unknown: !item.booth.length};
    }

    function show(item, day) {
        const find = key => item.card.querySelector('[data-' + key + ']');
        const cost = estimate(item, day);
        for (const [key, prop] of [['nights','nights'],['distance','miles']]) {
            const field = find(key);
            field.value = cost[prop];
            field.onchange = () => {
                if (field.value && field.validity.valid) day[prop] = Number(field.value);
                else delete day[prop];
                update();
            };
        }
        find('stay').hidden = !cost.nights;
        find('stay').querySelector('span').textContent = cost.nights + (cost.nights === 1 ? ' night' : ' nights');
        find('stay').title = 'Suggested hotel stay';
        find('drive').textContent = money(cost.fuel);
        find('hotel').textContent = money(cost.hotel);
        find('rent').textContent = cost.unknown ? 'Unconfirmed' : spread(cost.rent,cost.maxRent);
        find('estimate').textContent = spread(cost.low,cost.high) + (cost.unknown ? ' + booth' : ' est.');
        find('math').textContent = cost.trips + (cost.trips === 1 ? ' round trip' : ' round trips') +
            ' · ' + (cost.trips * 2 * cost.miles).toLocaleString('en-US') + ' mi · ' + rates.mpg +
            ' MPG · $' + rates.fuel.toFixed(2) + '/gal · ' + money(rates.hotel) + '/night';
        find('distance').closest('details').querySelector('summary span').lastChild.textContent = ' ' + cost.miles + ' mi from Greenville';
    }
    return {estimate, show, rates};
}

export function reports(root) {
    for (const form of root.querySelectorAll('[data-report]')) {
        const card = form.closest('.ed-card'), score = form.querySelector('.ed-votes');
        const remove = form.querySelector('[value=remove]');
        const label = card.querySelector('[data-rate-label]');
        const status = form.querySelector('[role=alert]');
        const renderScore = () => {
            for (const choice of score.querySelectorAll('input')) {
                choice.closest('label').classList.toggle('is-filled', choice.checked ||
                    (+choice.value > 0 && +choice.value <= Number(form.elements.rating.value)));
            }
        };
        form.onchange = renderScore;
        form.querySelector('[data-unrate]').onclick = () => {
            score.querySelectorAll('input').forEach(input => input.checked = false);
            renderScore();
        };
        renderScore();
        form.onsubmit = async event => {
            event.preventDefault();
            const intent = event.submitter?.value || 'save';
            const data = new FormData(form);
            data.set('intent', intent);
            if (intent !== 'remove' && !data.has('rating') && !data.get('gross')) {
                status.textContent = 'Choose a score or a sales range.';
                return;
            }
            status.textContent = '';
            const controls = form.querySelectorAll('input,select,button');
            controls.forEach(el => el.disabled = true);
            try {
                const response = await fetch(form.action, {
                    method:'POST', body:data, headers:{Accept:'application/json'}, cache:'no-store',
                });
                if (!response.ok) throw new Error();
                const {rating} = await response.json();
                if (!rating) throw new Error();
                const average = rating.average;
                card.dataset.average = average ?? '';
                card.querySelector('[data-rating-score]').textContent = average == null ? 'Unrated' :
                    average.toFixed(1) + ' / 5 · ' + rating.count;
                card.querySelectorAll('.ed-tents svg').forEach((el,i) =>
                    el.classList.toggle('empty', i >= Math.round(average || 0)));
                const gross = card.querySelector('[data-group-gross]');
                gross.hidden = !rating.gross && !gross.dataset.estimated;
                gross.querySelector('b').textContent = 'Est. ' + (rating.gross ?? gross.dataset.estimated);
                gross.querySelector('[data-history]').hidden = !!rating.gross;
                gross.querySelector('[data-reported]').hidden = !rating.gross;
                card.querySelector('[data-gross]').textContent = rating.gross ?? 'No range reported';
                remove.hidden = rating.mine == null && !rating.band;
                form.elements.attended.checked = false;
                for (const entry of score.querySelectorAll('input')) entry.checked = rating.mine === +entry.value;
                form.elements.gross.value = rating.band || '';
                renderScore();
                label.textContent = remove.hidden ? 'Rate show' : 'Your report';
                form.closest('details').open = false;
                form.closest('details').querySelector('summary').focus({preventScroll:true});
                root.querySelector('.ed-live').textContent = remove.hidden ? 'Report removed' : 'Report saved';
                card.querySelector('[data-receipt]').textContent = remove.hidden ? 'Report removed' : 'Report saved';
            } catch {
                status.textContent = 'Couldn’t update your report. Refresh and try again.';
            } finally {
                controls.forEach(el => el.disabled = false);
            }
        };
    }
}
