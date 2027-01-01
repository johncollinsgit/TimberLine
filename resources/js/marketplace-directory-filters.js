export function radius(point, center) {
    const rad = Math.PI / 180;
    const x = (center[1] - point[1]) * rad, y = (center[0] - point[0]) * rad;
    const a = Math.sin(y / 2) ** 2 + Math.cos(center[0] * rad) * Math.cos(point[0] * rad) * Math.sin(x / 2) ** 2;
    return 7918 * Math.asin(Math.sqrt(Math.min(1, a)));
}

export function directoryFilters(root, towns, trip, render) {
    const $ = selector => root.querySelector(selector);
    const panel = $('#ed-filters'), button = $('[data-filters]'), done = $('[data-done]');
    const checks = [...panel.querySelectorAll('input[type=checkbox]')];
    const location = $('[data-location]'), origin = $('[data-origin]'), find = $('[data-find]');
    const locate = $('[data-locate]'), chips = $('.ed-chips');
    const city = value => value.trim().toLowerCase().replace(/,/g,'').replace(/\s+/g,' ');
    const town = text => [...towns.keys()].find(k => city(text) === city(k));
    const open = value => {
        panel.hidden = !value;
        button.setAttribute('aria-expanded', String(value));
    };
    let center, label, request = 0, selected = {}, extra = [];
    function use(point, place) {
        center = point;
        label = place;
        location.textContent = point ? 'Straight-line distance from ' + label + '.' :
            'Choose a city and state or use your location for distance filters.';
        render();
    }
    function local() {
        const name = town(origin.value);
        const simple = origin.value.trim().toLowerCase();
        const nearby = [...towns.keys()].filter(k => k.split(',')[0].toLowerCase() === simple);
        const match = name || (nearby.length === 1 ? nearby[0] : null);
        return match ? [towns.get(match), match] : [null, ''];
    }
    [center, label] = local();
    if (center) location.textContent = 'Straight-line distance from ' + label + '.';
    else location.textContent = 'Choose a city and state or use your location.';
    button.onclick = () => open(panel.hidden);
    done.onclick = () => { if (selected.distance && !center) { origin.focus(); return; } open(false); button.focus(); };
    const clear = () => {
        checks.forEach(input => input.checked = false);
        $('[data-state]').value = '';
        request++;
    };
    $('[data-clear]').onclick = () => {clear(); render();};
    checks.forEach(input => input.onchange = () => render());
    origin.oninput = () => {request++;use(...local());};
    origin.onkeydown = e => { if (e.key === 'Enter') {e.preventDefault();find.click();} };
    find.onclick = async () => {
        const [point, place] = local();
        const version = ++request;
        if (point) return use(point, place);
        if (!origin.value.trim() || !root.dataset.googleMaps) {
            location.textContent = 'Choose a listed town or use your location.';
            return;
        }
        location.textContent = 'Looking up this location with Google Maps…';
        try {
            const {lookupMarketTown} = await import('./marketplace-map-provider.js');
            const result = await lookupMarketTown(root,origin.value.trim());
            if (version === request) use(result.point, result.address);
        } catch {
            if (version === request) location.textContent = 'No match. Try a city and state or a ZIP code.';
        }
    };
    locate.hidden = !navigator.geolocation;
    locate.onclick = () => {
        const version = ++request;
        location.textContent = 'Finding your location…';
        navigator.geolocation.getCurrentPosition(pos => {
            if (version !== request) return;
            origin.value = '';
            use([pos.coords.latitude, pos.coords.longitude], 'your location');
        }, () => {if (version === request) location.textContent = 'Location unavailable. Choose a town instead.';},
        {timeout:8000,maximumAge:60000});
    };
    function read() {
        selected = {};
        chips.replaceChildren();
        const checked = checks.filter(el => el.checked);
        for (const input of checked) {
            (selected[input.name] ??= []).push(input.value);
            const chip = document.createElement('button');
            chip.type = 'button';
            const name = input.closest('label').textContent.trim();
            chip.textContent = name + ' ×';
            chip.setAttribute('aria-label', 'Remove ' + name);
            chip.onclick = () => {input.checked = false;render();button.focus();};
            chips.append(chip);
        }
        extra = selected.details || [];
        if (selected.distance && center) {
            const from = document.createElement('span');
            from.textContent = 'From ' + label + ' · radius';
            chips.prepend(from);
        }
        const state = $('[data-state]');
        if (state.value) chips.prepend(Object.assign(document.createElement('button'), {
            type:'button', textContent:state.selectedOptions[0].textContent + ' ×',
            onclick:() => { state.value = '';render();button.focus(); },
        }));
        const count = checked.length + Number(!!state.value);
        chips.hidden = !count;
        $('[data-filter-count]').textContent = count || '';
        return count;
    }
    const accepts = (name, value) => !selected[name] || selected[name].includes(String(value));
    function matches(item, day) {
        const avg = item.card.dataset.average;
        const score = avg === '' ? 'none' : Number(avg) < 3 ? 'low' : Math.floor(Number(avg));
        const miles = center && item.point ? radius(item.point,center) : null;
        item.distance = miles;
        const band = miles == null ? null : [25,50,100,200].find(limit => miles <= limit) || 'far';
        const hotel = trip.estimate(item,day).nights > 0;
        return accepts('duration',Math.min(4,day.days)) && accepts('stars',score)
            && accepts('budget',item.card.dataset.band) && accepts('distance',band)
            && (!extra.includes('confirmed') || (!day.tentative && day.end >= root.dataset.today))
            && (!extra.includes('notes') || item.reviewed || day.tips.length)
            && (!extra.includes('apply') || day.apply) && (!extra.includes('fees') || item.booth.length)
            && (!extra.includes('sales') || item.card.querySelector('.ed-sales:not([hidden])'))
            && (hotel ? !extra.includes('day') || extra.includes('hotel') : !extra.includes('hotel') || extra.includes('day'));
    }
    return {read, clear, matches, finish(count) {
        done.textContent = selected.distance && !center ? 'Choose a location' : 'Show ' + count + (count === 1 ? ' event' : ' events');
    }, show(item) {
        const info = item.card.querySelector('[data-nearby-distance]');
        info.hidden = item.distance == null || !selected.distance;
        info.textContent = Math.round(item.distance) + ' mi from ' + label + ' · straight line';
    }};
}
