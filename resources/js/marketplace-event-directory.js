import {eventTracks} from './marketplace-directory-calendar.js';
import {reports, spread, tripSettings} from './marketplace-directory-costs.js';
import {directoryFilters, radius} from './marketplace-directory-filters.js';

const root = document.querySelector('[data-directory]');
if (root) directory(root);

function directory(root) {
    const $ = selector => root.querySelector(selector);
    const today = root.dataset.today;
    const query = $('[data-query]'), state = $('[data-state]'), saved = $('[data-saved]');
    const grid = $('[data-days]'), order = $('[data-order]');
    const period = $('[data-period]'), all = $('[data-all]'), weekend = $('[data-weekend]');
    const searchKey = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
        .replace(/['’]/g, '').replace(/&/g, ' and ').replace(/[^a-z0-9]+/g, ' ').trim();
    const cards = Array.from(root.querySelectorAll('[data-key]'), card => {
        const dates = JSON.parse(card.dataset.dates);
        const form = card.querySelector('.ed-favorite'), button = form.querySelector('button');
        const pick = card.querySelector('.ed-pick');
        const name = card.querySelector('h3').textContent;
        const text = searchKey([name, card.dataset.alias, card.dataset.place, card.querySelector('[data-venue]').textContent, ...dates.flatMap(date => date.tips.map(t => t.label)),
            ...Array.from(card.querySelectorAll('p,.ed-take,.ed-facts,[data-community] li'), el => el.textContent)].join(' '));
        for (const d of dates) d.days = Number(card.dataset.sellingDays) || 1 + (Date.parse(d.end) - Date.parse(d.start)) / 86400000;
        return {card, dates, form, button, pick, name, text, selected: null, place:card.dataset.place,
            pending:JSON.parse(card.dataset.pending),
            going:new Set(JSON.parse(card.dataset.going)), saves:new Set(JSON.parse(card.dataset.saves)), booth:JSON.parse(card.dataset.cost),
            point:JSON.parse(card.dataset.point), reviewed:card.hasAttribute('data-reviewed')};
    });

    // These are local show days. UTC arithmetic keeps browser timezones and DST from moving a weekend.
    const date = day => new Date(day + 'T00:00:00Z');
    const iso = day => day.toISOString().slice(0, 10);
    const add = (day, count) => iso(new Date(date(day).getTime() + count * 86400000));
    const monthShift = (month, count) => {
        const d = date(month + '-01');
        d.setUTCMonth(d.getUTCMonth() + count);
        return iso(d).slice(0, 7);
    };
    const monday = day => add(day, -((date(day).getUTCDay() + 6) % 7));
    const friday = add(monday(today), 4);
    const intersects = (d, from, to) => d.start <= to && d.end >= from;
    const format = (day, options) => date(day).toLocaleDateString('en-US', {timeZone:'UTC', ...options});
    const monthTitle = month => format(month + '-01', {month:'long', year:'numeric'});
    function range(from, to, year = false) {
        const label = format(from, {month:'short', day:'numeric'});
        const end = from === to ? '' : '–' + (from.slice(0,7) === to.slice(0,7) ? +to.slice(8) : format(to, {month:'short', day:'numeric'}));
        return label + end + (year ? ', ' + from.slice(0,4) : '');
    }
    const personal = $('[data-mine]'), listToggle = $('[data-list]');
    let mine = false, panel = false, returnCalendar;
    const planned = (i,d) => i.going.has(d.start) || i.saves.has(d.start);
    const bookedFrom = d => d.setup?.optional ? d.start : (d.setup?.day || d.start);
    const clash = (a,b) => bookedFrom(a) <= b.end && bookedFrom(b) <= a.end;
    let month = today.slice(0,7), mode = 'month', selected = '', savedOnly = false;
    const active = (button, value) => button.setAttribute('aria-pressed', String(value));
    let view = 'calendar', letter = '', drawMap, mapLoading, region = {}, restoreTimer;
    const tabs = [...root.querySelectorAll('[data-view]')];
    const town = $('[data-town]'), distance = $('[data-radius]'), jump = $('[data-month]');
    const towns = new Map(cards.filter(i => i.point).sort((a,b) => a.place.localeCompare(b.place)).map(i => [i.place,JSON.parse(i.card.dataset.townPoint)]));
    for (const name of towns.keys()) {
        town.add(new Option(name, name));
        $('#ed-towns').append(new Option(name, name));
    }
    const prior = history.state?.directory;
    const trip = tripSettings(root, render, prior?.rates);
    const filters = directoryFilters(root, towns, trip, render);
    const btn = (text, func) => {
        const b = document.createElement('button');
        b.textContent = text;
        b.type = 'button';
        b.onclick = func;
        return b;
    };
    const eventCount = n => n + (n === 1 ? ' event' : ' events');
    const dateCount = n => n + (n === 1 ? ' date' : ' dates');
    const multi = cards.flatMap(i => i.dates.map(d => ({i,d})));
    const months = multi.map(({d}) => d.start.slice(0,7)).concat(month).sort();
    const startMonth = months[0].slice(0,4) + '-01', lastMonth = months.at(-1).slice(0,4) + '-12';
    for (let m = startMonth; m <= lastMonth; m = monthShift(m,1)) jump.add(new Option(monthTitle(m),m));
    const noteMatches = item => item.card.hasAttribute('data-reviewed') || item.dates.some(d => d.tips.length);

    const pendingToggle = $('[data-pending-toggle]'), waiting = $('#ed-waiting');
    pendingToggle.onclick = () => {
        waiting.hidden = !waiting.hidden;
        pendingToggle.setAttribute('aria-expanded',String(!waiting.hidden));
    };
    // A prior month gives the show a place in the planning year, without assigning a weekend.
    function pendingShows(entries) {
        const items = view === 'calendar' && mode === 'month' && !mine && !savedOnly
            ? entries.filter(i => i.pending.includes(month)).sort((a,b) => a.name.localeCompare(b.name)) : [];
        pendingToggle.hidden = !items.length;
        if (!items.length || waiting.dataset.pendingMonth !== month) {
            waiting.hidden = true;
            pendingToggle.setAttribute('aria-expanded','false');
        }
        waiting.dataset.pendingMonth = month;
        const holder = waiting.querySelector('div');
        holder.replaceChildren();
        if (!items.length) return;
        pendingToggle.textContent = 'Dates pending · ' + items.length;
        waiting.querySelector('h3').textContent = 'Previously held in ' + format(month+'-01',{month:'long'});
        for (const item of items) {
            const dates = [...item.eligible].reverse();
            const b = btn('', () => {display(item,dates);visit(item);});
            const photo = item.el.querySelector('.ed-thumb').cloneNode();
            const info = text('span',item.name);
            info.append(text('small',item.place + ' · ' + dates[0].start.slice(0,4)));
            b.append(photo, info);
            holder.append(b);
            if (opened === item) display(item,dates);
        }
    }

    function calendar(entries) {
        pendingShows(entries);
        jump.value = month;
        $('[data-move="-1"]').disabled = month <= startMonth;
        $('[data-move="1"]').disabled = month >= lastMonth;
        const first = month + '-01', last = monthShift(month, 1) + '-01';
        const fragment = document.createDocumentFragment();
        const current = document.activeElement?.dataset.day;
        const chooseEvent = (item,day) => {
            if (day.start.slice(0,7) !== month && day.end.slice(0,7) !== month) month = day.start.slice(0,7);
            item.selected = day.start;
            if (!visible.includes(item) || !item.choices.includes(day)) selected = '';
            render();
            visit(item);
        };
        for (let week = monday(first); week < last; week = add(week, 7)) {
            const row = document.createElement('div');
            row.className = 'ed-week';
            for (let col = 0; col < 5; col++) {
                const start = add(week, col), end = col === 4 ? add(start, 2) : start;
                const button = document.createElement('button');
                button.type = 'button';
                button.dataset.day = start;
                const count = entries.filter(item => item.eligible.some(d => intersects(d, start, end))).length;
                button.setAttribute('aria-label', (col === 4 ? 'Weekend ' : '') + range(start, end, true)
                    + ', ' + count + (count === 1 ? ' event' : ' events'));
                active(button, selected === start);
                for (let day = start; day <= end; day = add(day, 1)) {
                    const cell = document.createElement('span');
                    cell.textContent = +day.slice(-2);
                    if (day < first || day >= last) cell.className = 'ed-adjacent';
                    if (entries.some(item => item.eligible.some(d => intersects(d, day, day)))) cell.classList.add('ed-dot');
                    if (day === today) cell.setAttribute('aria-current', 'date');
                    button.append(cell);
                }
                if (col === 4 && count) {
                    const badge = document.createElement('small');
                    badge.textContent = count;
                    badge.setAttribute('aria-hidden','true');
                    button.append(badge);
                }
                row.append(button);
            }
            eventTracks(row,week,entries,{add,range,chooseEvent});
            fragment.append(row);
        }
        for (const label of fragment.querySelectorAll('.ed-track')) {
            // On narrow screens the date button opens the full list. Strips are visual only.
            if (window.matchMedia('(max-width: 799px)').matches && !label.dataset.initials) {
                label.tabIndex = -1;
                label.setAttribute('aria-hidden','true');
            }
        }
        grid.style.setProperty('--weeks',String(fragment.childNodes.length));
        grid.replaceChildren(fragment);
        $('[data-setup-legend]').hidden = view !== 'calendar' || !grid.querySelector('.ed-setup');
        $('[data-estimated-legend]').hidden = view !== 'calendar' || mode === 'all' || !grid.querySelector('[data-tentative=yes]');
        if (current) grid.querySelector('[data-day="' + current + '"]')?.focus({preventScroll:true});
        active(weekend, selected === friday);
        active(all, mode === 'all');
    }

    let visible = [], opened, opener;
    const reserve = $('[data-reserve]'), modal = $('.ed-popup'), list = $('.ed-list');
    const close = $('[data-close]'), prev = $('[data-previous]'), next = $('[data-next]');
    function navigation() {
        const index = visible.indexOf(opened);
        prev.disabled = index <= 0;
        next.disabled = index < 0 || index === visible.length - 1;
        $('[data-position]').textContent = index < 0 ? 'Event details' : (index + 1) + ' of ' + visible.length;
    }
    function park() {
        if (!opened) return;
        opened.card.querySelector('h3').removeAttribute('id');
        reserve.append(opened.card);
        opened = null;
    }
    function visit(item) {
        if (!item?.choice) return;
        if (!modal.open) opener = document.activeElement;
        park();
        opened = item;
        item.card.querySelector('h3').id = 'ed-title';
        $('[data-content]').append(item.card);
        navigation();
        if (!modal.open) modal.showModal();
        modal.scrollTop = 0;
        close.focus({preventScroll:true});
    }
    close.onclick = () => modal.close();
    modal.onclick = e => {
        if (e.target === modal) {
            const box = modal.getBoundingClientRect();
            if (e.clientX < box.left || e.clientX > box.right || e.clientY < box.top || e.clientY > box.bottom) modal.close();
        }
    };
    modal.onclose = () => {
        park();
        render();
        const restored = opener?.dataset.show && grid.querySelector('[data-show="' + opener.dataset.show + '"]');
        (opener?.offsetWidth ? opener : restored || (period.offsetWidth ? period : jump)).focus({preventScroll:true});
    };
    prev.onclick = () => visit(visible[visible.indexOf(opened)-1]);
    next.onclick = () => visit(visible[visible.indexOf(opened)+1]);
    const text = (type, value) => {
        const el = document.createElement(type);
        el.textContent = value;
        return el;
    };
    function row(item) {
        const el = document.createElement('div');
        el.className = 'ed-row';
        const peek = btn('', () => visit(item));
        peek.className = 'ed-peek';
        const img = item.card.querySelector('.ed-photo').cloneNode();
        img.className = 'ed-thumb';
        img.alt = '';
        const info = document.createElement('span');
        const quick = btn('', () => item.form.requestSubmit(item.button));
        quick.className = 'ed-quick';
        quick.append(item.button.querySelector('svg').cloneNode(true));
        const frame = text('span','');
        frame.className = 'ed-frame';
        frame.append(img);
        const portrait = item.card.querySelector('.ed-portrait');
        if (portrait) {
            const tag = text('span','John’s note');
            tag.prepend(portrait.cloneNode());
            frame.append(tag);
        }
        info.className = 'ed-overview';
        peek.append(frame, info);
        el.append(peek,quick);
        reserve.append(item.card);
        list.append(el);
        Object.assign(item,{el, peek, info, quick});
    }
    cards.forEach(row);
    function display(item, choices) {
        const {card, pick, form, info, quick} = item;
        const choice = choices.find(d => d.start === item.selected) || choices[0];
        item.choice = choice;
        const label = range(choice.start,choice.end,true);
        const saved = item.saves.has(choice.start);
        for (const control of [item.button, quick]) {
            active(control, saved);
            control.setAttribute('aria-label', (saved ? 'Unsave ' : 'Save ') + item.name + ' · ' + label);
        }
        form.elements.saved.value = saved ? '0' : '1';
        form.elements.day.value = choice.start;
        card.querySelector('.ed-when').textContent = (choice.estimate ? 'Est. ' : item.pending.length ? 'Last held ' : '') + label;
        const attend = card.querySelector('[data-attend]');
        const going = item.going.has(choice.start);
        attend.hidden = (choice.end < today || !!choice.estimate) && !going;
        attend.textContent = going ? '✓ Going' : 'I’m going';
        attend.title = going ? 'Remove from My calendar' : 'Add to My calendar';
        active(attend,going);
        const dateTag = card.querySelector('[data-tentative]');
        dateTag.hidden = !choice.tentative && !item.pending.length;
        dateTag.textContent = choice.estimate ? 'Estimated date' : item.pending.length ? 'Date pending' : 'Tentative dates';
        const reason = card.querySelector('[data-calendar-note]');
        reason.hidden = !choice.estimate && !item.pending.length;
        reason.querySelector('span').textContent = choice.estimate || (item.pending.length
            ? 'No date confirmed for ' + item.pending[0].slice(0,4) + '. Details are from the previous edition.' : '');
        const setup = card.querySelector('[data-setup-info]');
        setup.hidden = !choice.setup;
        setup.textContent = choice.setup ? 'Setup · ' + format(choice.setup.day,{weekday:'short',month:'short',day:'numeric'}) + ' · ' + choice.setup.note : '';
        const notice = card.querySelector('[data-plan-status]');
        notice.textContent = choice.conflict ? 'Overlaps ' + choice.conflict : going ? 'On My calendar · Private' : saved ? 'Considering · Private' : '';
        card.querySelector('[data-past]').hidden = choice.end >= today || !!item.pending.length;
        const duration = choice.days + (choice.days === 1 ? ' day' : ' days');
        card.querySelector('[data-duration]').textContent = duration;
        const community = card.querySelector('[data-community]');
        community.querySelectorAll('[data-date-tip]').forEach(node => node.remove());
        for (const tip of choice.tips) {
            const note = text('li','');
            note.dataset.dateTip = '';
            note.append(text('b',tip.group + ' · '), document.createTextNode(tip.label));
            community.append(note);
        }
        card.querySelector('[data-advice]').hidden = !community.childElementCount;
        if (pick) {
            pick.hidden = choices.length < 2;
            pick.replaceChildren(...choices.map(d => new Option((d.estimate ? 'Est. ' : '') + range(d.start, d.end,true) + (item.saves.has(d.start) ? ' ♥' : ''), d.start, false, choice === d)));
        }
        const application = card.querySelector('.ed-apply');
        application.hidden = !choice.apply;
        if (choice.apply) application.href = choice.apply;
        else application.removeAttribute('href');
        trip.show(item,choice);
        filters.show(item);
        const cost = trip.estimate(item, choice);
        const fee = item.booth.length ? spread(cost.rent,cost.maxRent) + ' booth' : 'Fee pending';
        const relative = item.distance != null && (!card.querySelector('[data-nearby-distance]').hidden || order.value === 'distance');
        const distanceLabel = relative ? Math.round(item.distance) + ' mi radius' : cost.miles + ' mi from Greenville';
        const score = card.dataset.average;
        const metrics = text('span','');
        metrics.className = 'ed-metrics';
        metrics.append(text('b',fee));
        if (!cost.unknown) metrics.append(text('span',spread(cost.low,cost.high) + ' est. trip'));
        else metrics.append(text('span',spread(cost.low,cost.high) + ' travel'));
        if (cost.nights) {
            const stay = card.querySelector('[data-stay]').cloneNode(true);
            stay.removeAttribute('data-stay');
            metrics.append(stay);
        }
        const when = text('small', item.pending.length ? 'Date pending · Last held ' + label
            : label + (choice.estimate ? ' · Estimated' : choice.tentative ? ' · Tentative' : choice.end < today ? ' · Past' : choices.length > 1 ? ' · +' + (choices.length-1) + ' dates' : ' · ' + duration));
        if (score !== '') {
            const rating = text('span', Number(score).toFixed(1) + '/5');
            rating.prepend(card.querySelector('.ed-tents svg').cloneNode(true));
            when.append(rating);
        }
        info.replaceChildren(when,text('strong',item.name),text('span',item.place + ' · ' + distanceLabel),metrics);
        item.sort = {date:item.order, booth:cost.unknown ? Infinity : cost.rent, total:cost.unknown ? Infinity : cost.low,
            distance:relative ? item.distance : cost.miles, rating:score === '' ? Infinity : -Number(score)};
        if (choice.setup) info.append(text('em','Setup · ' + format(choice.setup.day,{weekday:'short',month:'short',day:'numeric'}) + (choice.setup.optional ? ' option' : '')));
        if (going || saved) info.append(text('em',going ? '✓ Going' : 'Considering'));
        if (choice.conflict) info.append(text('em','Overlaps ' + choice.conflict));
        const due = card.querySelector('.ed-due');
        if (due && !saved) info.append(text('em',due.textContent));
    }

    function planner(entries) {
        const year = month.slice(0,4);
        const allPlans = multi.filter(({i,d}) => planned(i,d));
        const plans = allPlans.filter(({d}) => d.start.startsWith(year)).sort((a,b) => a.d.start.localeCompare(b.d.start));
        const watched = allPlans.filter(({d}) => d.end < today && !d.start.startsWith(year));
        const summary = $('[data-summary]'), itinerary = $('[data-itinerary]');
        const committed = plans.filter(({i,d}) => i.going.has(d.start));
        const included = plans.filter(({i,d}) => d.include ?? i.going.has(d.start));
        const costs = included.map(({i,d}) => trip.estimate(i,d));
        const sum = k => costs.reduce((t,c) => t+c[k],0);
        const missing = costs.filter(c => c.unknown).length;
        // Charge only the package price when every included day buys the same booth bundle.
        const packages = [...new Set(included.map(({i}) => i).filter(i => i.card.dataset.bundle))];
        const savings = packages.reduce((total,item) => {
            const bundle = JSON.parse(item.card.dataset.bundle);
            const count = included.filter(({i}) => i === item).length;
            return total + (count === bundle.dates ? Math.max(0,count * item.booth[0] - bundle.price) : 0);
        },0);
        const discount = ['georgia-apple','artfields'].reduce((sum,id) => {
            const count = included.filter(({i}) => i.card.dataset.key === id).length;
            if (id === 'georgia-apple' && count === 2) return sum + 100;
            return sum + (id === 'artfields' && count >= 2 ? 25 : 0);
        },savings);
        const total = spread(sum('low')-discount,sum('high')-discount);
        for (const {d} of multi) {
            const conflict = allPlans.find(p => p.d !== d && clash(p.d,d) && p.i.going.has(p.d.start))
                || allPlans.find(p => p.d !== d && clash(p.d,d));
            d.conflict = conflict ? conflict.i.name + (conflict.i.going.has(conflict.d.start) ? ' · Going' : ' · Considering') : '';
        }
        summary.textContent = year + ' · ' + committed.length + ' going';
        $('[data-year-name]').textContent = year + ' budget';
        $('[data-year-total]').textContent = total + ' · ' + dateCount(included.length) + ' included' + (missing ? ' · ' + missing + ' missing fees' : '') + (discount ? ' · $' + discount + ' package savings' : '');
        $('[data-year-plan]').textContent = 'View My calendar';
        const months = $('[data-months]');
        months.replaceChildren();
        for (let k=1; k<=12; k++) {
            const m = year + '-' + String(k).padStart(2,'0');
            const last = add(monthShift(m,1) + '-01',-1);
            const booked = plans.filter(p => p.d.start.startsWith(m));
            const count = entries.filter(i => i.eligible.some(d => intersects(d,m+'-01',last))).length;
            const b = btn('', () => {month = m;choose('');$('.ed-year').open = false;});
            b.append(text('strong',format(m+'-01',{month:'short'})),text('small',eventCount(count)));
            if (booked.length) b.append(text('span',booked.length + ' saved'));
            active(b,m === month && mode==='month');
            months.append(b);
        }
        itinerary.replaceChildren();
        for (const {i,d} of plans) {
            const line = document.createElement('div'), cost = trip.estimate(i,d);
            const check = document.createElement('input');
            check.type = 'checkbox';
            check.checked = d.include ?? i.going.has(d.start);
            check.setAttribute('aria-label','Include ' + i.name + ' on ' + d.start + ' in budget');
            check.onchange = () => {
                d.include = check.checked;
                render();
                itinerary.querySelectorAll('input')[plans.findIndex(p=>p.d===d)]?.focus({preventScroll:true});
            };
            const b = btn((d.estimate ? 'Est. ' : '') + range(d.start,d.end) + ' · ' + i.name, () => showSaved(i,d));
            b.append(text('small',i.going.has(d.start) ? 'Going' : 'Considering'));
            if (d.conflict) b.append(text('em','Overlap'));
            line.append(check, b, text('strong',spread(cost.low,cost.high) + (cost.unknown ? ' + booth' : '')));
            itinerary.append(line);
        }
        if (watched.length) {
            itinerary.append(text('strong','Saved past editions'));
            for (const {i,d} of watched) itinerary.append(btn(i.name + ' · ' + d.start.slice(0,4), () => showSaved(i,d)));
        }
    }
    function showSaved(i,d) {
        reset();
        mode = 'all';
        mine = true;
        view = 'calendar';
        month = d.start.slice(0,7);
        i.selected = d.start;
        render();
        visit(i);
    }

    function index(entries) {
        const letters = $('[data-letters]'), results = $('[data-index]');
        letters.replaceChildren();
        for (const first of ['All',...new Set(entries.map(i => i.name[0].toUpperCase()).sort())]) {
            const b = btn(first, () => {letter = first === 'All' ? '' : first; render();});
            active(b,(letter || 'All') === first);
            letters.append(b);
        }
        results.replaceChildren(...visible.map(i => btn(i.name,() => visit(i))));
    }

    function clearRegion() {
        region = {};
        town.value = '';
        distance.value = '0';
        $('[data-map-status]').textContent = '';
        $('[data-geocode] input').value = '';
    }
    function inRegion(i) {
        if (region.bounds) {
            const [south,north,west,east] = region.bounds;
            return i.point && i.point[0]>=south && i.point[0]<=north && i.point[1]>=west && i.point[1]<=east;
        }
        if (!region.spot) return true;
        if (town.value && +distance.value === 0) return i.place === town.value;
        return i.point && radius(i.point,region.spot) <= (+distance.value || 25);
    }
    function updateMap() {
        if (drawMap) return drawMap(visible, region);
        if (mapLoading) return;
        mapLoading = true;
        const filter = selection => {
            clearRegion();
            region = selection;
            if (region.spot) distance.value = '25';
            render();
        };
        import('./marketplace-directory-map.js').then(module => module.openMap(root,filter,visit,range)).then(draw => {
            drawMap = draw;
            if (view === 'map') draw(visible,region);
        }).catch(() => {
            mapLoading = false;
            $('[data-map-status]').textContent = 'Map unavailable. Choose a town or use the event list.';
        });
    }
    function render() {
        if (view === 'map' && !selected) mode = 'all';
        $('.ed-controls .ed-shortcuts').hidden = view === 'map';
        const filterCount = filters.read();
        const words = searchKey(query.value).split(' ');
        const entries = [];
        for (const item of cards) {
            const match = (!state.value || item.place.split(/[, /]+/).includes(state.value))
                && words.every(w => (view === 'name' ? searchKey(item.name + ' ' + item.card.dataset.alias) : item.text).includes(w)) && inRegion(item);
            item.eligible = match ? item.dates.filter(d => (!mine || planned(item,d)) && (!savedOnly || item.saves.has(d.start)) && filters.matches(item,d)) : [];
            if (item.eligible.length) entries.push(item);
        }
        for (const tab of tabs) active(tab,!mine && !savedOnly && view === tab.dataset.view);
        query.placeholder = view === 'name' ? 'Search by event name' : 'Search events, towns or notes';
        query.setAttribute('aria-label', query.placeholder);
        $('.ed-find').hidden = view !== 'name' && !query.value;
        order.options[0].textContent = view === 'name' ? 'Name A–Z' : 'Suggested';
        $('.ed-calendar').hidden = view !== 'calendar' || mode === 'all';
        $('.ed-section-title').textContent = view === 'name' ? 'Name search' : view === 'map' ? 'Map search' : '';
        $('.ed-controls .ed-month').hidden = view !== 'calendar';
        $('.ed-map').hidden = view !== 'map';
        $('.ed-names').hidden = view !== 'name';
        root.dataset.viewing = view;
        planner(entries);
        calendar(entries);
        const isList = view === 'name' || (view === 'calendar' && mode === 'all');
        root.dataset.layout = isList ? 'list' : panel ? 'split' : 'wide';
        root.dataset.personal = mine ? 'yes' : 'no';
        active(personal,mine);
        active(listToggle,panel);
        listToggle.hidden = isList;
        listToggle.querySelector('span').textContent = panel ? 'Hide list' : 'List';
        $('.ed-rail').hidden = view === 'calendar' && isList;
        $('[data-going-count]').textContent = cards.reduce((n,i) => n+i.going.size,0);
        const caption = $('[data-scope]'), clearDates = $('[data-period-clear]');
        clearDates.hidden = mode === 'all' || (!selected && view === 'calendar');
        $('[data-setup-legend]').hidden ||= mode === 'all';
        $('.ed-empty-plan').hidden = !mine || !!grid.querySelector('.ed-track');
        const from = selected || month + '-01';
        const to = !selected ? add(monthShift(month, 1) + '-01', -1)
            : date(from).getUTCDay() === 5 ? add(from, 2) : from;
        period.textContent = mode === 'all' ? (savedOnly ? 'Saved events' : view === 'name' ? 'All names' : 'All dates')
            : selected ? range(from, to, true) : 'Events in ' + format(from, {month:'long'});
        visible = [];
        const available = [];
        for (const item of cards) {
            const matches = item.eligible.filter(d => mode === 'all' || intersects(d, from, to));
            const future = matches.filter(d => d.end >= today);
            item.choices = view === 'map' && !selected ? [...future,...matches.filter(d => d.end < today).reverse()]
                : future.length && !savedOnly && !mine ? future : savedOnly || mine ? matches : matches.slice().reverse();
            if (matches.length) available.push(item);
            item.el.hidden = !matches.length || (view === 'name' && letter && !item.name.toUpperCase().startsWith(letter));
            if (item.el.hidden) continue;
            item.order = future.length ? +future[0].start.replaceAll('-', '') : 1e8 - +item.choices[0].start.replaceAll('-', '');
            display(item, item.choices);
            visible.push(item);
        }
        visible.sort((a,b) => (order.value && a.sort[order.value] - b.sort[order.value]) ||
            (view === 'name' ? 0 : a.order - b.order || Number(noteMatches(b)) - Number(noteMatches(a))) || a.name.localeCompare(b.name));
        visible.forEach((item, i) => {
            if (list.children[i] !== item.el) list.insertBefore(item.el, list.children[i]);
        });
        if (view === 'name') index(available);
        if (view === 'map') updateMap();
        if (opened) navigation();
        $('[data-total]').textContent = eventCount(visible.length);
        clearDates.textContent = (selected ? range(from,to) : monthTitle(month)) + ' ×';
        const allInMonth = entries.filter(item => item.eligible.some(d=>intersects(d,month+'-01',add(monthShift(month,1)+'-01',-1))));
        const pending = view === 'map' ? visible.filter(item => !item.point).length : 0;
        caption.textContent = view === 'map' || view === 'name' ? eventCount(visible.length) + (pending ? ' · ' + pending + ' unpinned' : '') : (mine ? 'My calendar · ' : savedOnly ? 'Saved · ' : '') +
            eventCount(mode === 'month' ? allInMonth.length : visible.length);
        root.querySelector('[data-legend]').hidden = !mine;
        root.dataset.all = mode === 'all' ? 'yes' : 'no';
        filters.finish(visible.length);
        const count = cards.reduce((n,i) => n+i.saves.size,0);
        $('[data-count]').textContent = count;
        active(saved, savedOnly);
        $('.ed-blank').hidden = !!visible.length;
        $('.ed-blank h3').textContent = savedOnly && !count ? 'No saved events yet' : 'No matching events';
        $('[data-reset]').hidden = !savedOnly && !query.value && !state.value && !filterCount && !letter && !region.bounds && !region.spot
            && !selected && mode === (view === 'calendar' ? 'month' : 'all') && (view !== 'calendar' || month === today.slice(0,7));
        $('[data-clear-area]').hidden = !region.spot && !region.bounds;
        $('[data-region]').hidden = view === 'map' || (!region.spot && !region.bounds);
        $('[data-region]').textContent = (region.label || 'Map area') + ' ×';
        clearTimeout(restoreTimer);
        restoreTimer = setTimeout(() => {
            // Keep the current search in this history entry only. No saved reviews, ratings or device position.
            history.replaceState({...history.state, directory:{month,mode,selected,savedOnly,mine,panel,q:query.value,state:state.value,view,
                order:order.value,rates:trip.rates,dates:Object.fromEntries(cards.filter(i => i.selected).map(i => [i.card.dataset.key,i.selected]))}},'');
        },120);
    }
    function reveal() {
        if (window.matchMedia('(max-width: 799px)').matches) {
            period.focus({preventScroll:true});
            period.scrollIntoView({block:'start'});
        }
    }
    function choose(day) {
        selected = day === selected ? '' : day;
        panel = !!selected;
        mode = 'month';
        cards.forEach(i => i.selected = null);
        render();
        if (selected) reveal();
    }
    grid.addEventListener('click', e => {
        const choice = e.target.closest('button');
        if (choice?.hasAttribute('data-day')) choose(choice.dataset.day);
    });
    jump.onchange = () => {month = jump.value;choose('');};
    root.querySelectorAll('[data-move]').forEach(button => button.onclick = () => {
        month = monthShift(month, Number(button.dataset.move));
        choose('');
    });
    weekend.onclick = () => {month = today.slice(0,7);choose(friday);};
    all.onclick = () => {mode = view === 'calendar' && mode === 'all' ? 'month' : 'all';selected = '';panel = false;render();};
    listToggle.onclick = () => {panel = !panel;render();};
    $('[data-hide-list]').onclick = () => {panel = false;render();listToggle.focus();};
    $('[data-browse]').onclick = () => {mine=false;render();};
    personal.onclick = () => {
        reset();
        mine = true;
        view = 'calendar';
        mode = 'month';
        panel = false;
        render();
    };
    saved.onclick = () => {
        const save = !savedOnly;
        reset();
        savedOnly = save;
        view = 'calendar';
        mode = save || view !== 'calendar' ? 'all' : 'month';
        render();
        if (savedOnly) reveal();
    };
    for (const tab of tabs) tab.onclick = () => {
        const previous = view;
        if (tab.dataset.view === 'map') {
            if (previous !== 'map') returnCalendar = {month, selected, mode, panel, mine, savedOnly};
            view = 'map';
            reset();
            render();
            return;
        }
        if (previous === 'map' && tab.dataset.view === 'calendar' && returnCalendar) {
            view = 'calendar';
            reset();
            ({month,selected,mode,panel,mine,savedOnly} = returnCalendar);
            returnCalendar = null;
            render();
            return;
        }
        if (mine || savedOnly) { reset(); mode = 'month'; }
        panel = false;
        view = tab.dataset.view;
        letter = '';
        if (view === 'name' && previous === 'calendar') selected = '';
        if (!selected && !query.value && previous !== view) {
            if (view === 'name' || view === 'map') mode = 'all';
            if (view === 'calendar') mode = 'month';
        }
        render();
        if (view === 'name') query.focus({preventScroll:true});
    };
    query.oninput = () => {
        letter = '';
        if (!selected) mode = query.value.trim() || savedOnly || view !== 'calendar' ? 'all' : 'month';
        render();
    };
    order.onchange = () => render();
    state.onchange = () => {letter = '';render();};
    town.onchange = () => {
        const name = town.value, span = distance.value;
        clearRegion();
        if (name) {
            town.value = name;
            distance.value = span;
            region = {spot:towns.get(name),label:name};
            panel = true;
        }
        render();
    };
    distance.onchange = () => {
        if (!region.spot) {
            town.value = 'Greenville, SC';
            town.onchange();
        } else render();
    };
    $('[data-region]').onclick = $('[data-clear-area]').onclick = () => {clearRegion();render();};
    $('[data-period-clear]').onclick = () => { selected = ''; mode = view === 'calendar' ? 'month' : 'all'; panel = false;render(); };
    $('[data-year-plan]').onclick = () => {
        personal.click();$('.ed-year').open = false;
    };
    function reset() {
        savedOnly = mine = panel = false;
        mode = view === 'calendar' ? 'month' : 'all';
        order.value = letter = state.value = query.value = selected = '';
        clearRegion();
        filters.clear();
        cards.forEach(i => i.selected = null);
    }
    root.querySelectorAll('[data-reset]').forEach(button => button.onclick = () => {
        month = today.slice(0,7);
        reset();render();(query.offsetWidth ? query : period).focus();
    });
    const error = $('.ed-error');
    for (const item of cards) {
        if (item.pick) item.pick.onchange = () => {
            item.selected = item.pick.value;
            render();
        };
        const going = item.card.querySelector('[data-attend]');
        going.onclick = () => persist(true);
        item.form.onsubmit = event => {
            event.preventDefault();
            persist(false);
        };
        async function persist(plan) {
            if (item.button.disabled) return;
            const data = new FormData(item.form);
            if (plan) {
                data.set('list','going');
                data.set('saved', item.going.has(data.get('day')) ? '0' : '1');
            }
            item.button.disabled = item.quick.disabled = going.disabled = true;
            error.hidden = true;
            try {
                const response = await fetch(item.form.action, {
                    method:'POST', body:data, headers:{Accept:'application/json'}, cache:'no-store',
                });
                if (!response.ok) throw new Error();
                const result = await response.json();
                if (typeof result.saved !== 'boolean') throw new Error();
                const store = plan ? item.going : item.saves, day = data.get('day');
                if (result.saved) store.add(day);
                else store.delete(day);
                if (plan) delete item.choice.include;
                $('.ed-live').textContent = item.name + (result.saved ? ' added to ' : ' removed from ') + (plan ? 'My calendar' : 'Saved');
                if (!result.saved && opened === item && ((!plan && savedOnly) || (mine && !planned(item,item.choice)))) modal.close();
                render();
                if (item.el.hidden && !opened) period.focus();
            } catch {
                error.hidden = false;
                error.textContent = 'Couldn’t update this date. Refresh and try again.';
                if (opened === item) item.card.querySelector('.ed-card-top').after(error);
                else item.el.append(error);
            } finally {
                item.quick.disabled = item.button.disabled = going.disabled = false;
            }
        };
    }
    reports(root);
    if (prior) {
        ({month,mode,selected,savedOnly,view,mine = false,panel = !!selected} = prior);
        order.value = prior.order ?? '';state.value = prior.state;query.value = prior.q;
        cards.forEach(i => i.selected = prior.dates[i.card.dataset.key]);
    }
    for (const el of ['.ed-rail','.ed-tabs','.ed-toolbar','.ed-results']) $(el).hidden = false;
    render();
    window.matchMedia('(max-width: 799px)').addEventListener('change', render);
    window.addEventListener('pageshow', e => { if (e.persisted) window.location.reload(); });
}
