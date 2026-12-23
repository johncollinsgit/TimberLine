import '../css/marketplace-stops.css';

const basket = document.documentElement.hasAttribute('data-basket-preview') && !document.documentElement.hasAttribute('data-market-tent');
const key = 'mm-public-stops-v1';
const limit = 24;
const notice = 'Hours and locations can change. Check each event page before you go.';
const dateLabel = time => new Date(time).toLocaleString('en-US', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/New_York',
}) + ' ET';
const clean = (text, max) => typeof text === 'string' ? text.replace(/\s+/g, ' ').trim().slice(0, max) : '';

function publicStop(raw) {
    if (!raw || typeof raw.path !== 'string' || !/^\/markets\/[a-z0-9_-]+$/i.test(raw.path)
        || !Number.isFinite(raw.ends) || raw.ends <= Date.now()
        || !Number.isFinite(raw.listed) || Math.abs(raw.listed) > 8640000000000000) return null;
    const title = clean(raw.title, 160);
    const address = clean(raw.address, 3000);
    const when = clean(raw.when, 140);
    if (!title || !address || !when) return null;
    const point = Array.isArray(raw.point) && raw.point.length === 2 && raw.point.every(Number.isFinite)
        && Math.abs(raw.point[0]) <= 90 && Math.abs(raw.point[1]) <= 180 ? raw.point : null;
    return {path: raw.path, title, address, when, point, listed: raw.listed, ends: raw.ends};
}

function stopFromCard(card, listed) {
    const time = card.querySelector('[data-date]');
    const link = card.querySelector('[data-event-link]');
    if (!link || !time || link.origin !== location.origin) return null;
    const end = card.dataset.eventEnd || '';
    // The server supplies market-local hours, including the daylight saving abbreviation.
    const when = card.dataset.range
        ? card.dataset.range + ' · Check daily hours'
        : card.dataset.visitHours || time.textContent;
    return publicStop({
        path: link.pathname, title: link.textContent, address: card.querySelector('[data-event-address]')?.textContent,
        point: [Number(card.dataset.lat), Number(card.dataset.lng)], ends: Date.parse(end), when, listed,
    });
}

function node(tag, text = '', className = '') {
    const element = document.createElement(tag);
    element.className = className;
    element.textContent = text;
    return element;
}

function eventLink(stop) {
    const link = node('a', stop.title);
    link.href = stop.path;
    return link;
}

function action(text, label, handler) {
    const button = node('button', text, 'text-button');
    button.type = 'button';
    button.setAttribute('aria-label', label);
    button.addEventListener('click', handler);
    return button;
}

export function attachMarketStops(root, showMap) {
    let map;
    const planner = root.querySelector('[data-stop-planner]');
    if (!planner) return;
    const find = name => planner.querySelector('[data-' + name + ']');
    const controls = new Map();
    const current = new Map();
    const list = find('stop-list');
    const status = find('stop-status');
    const summary = planner.querySelector('summary');
    const manual = find('manual-copy');
    let plotted = false;
    let stops = [];
    let persistent = true;
    const openPlan = () => {
        planner.querySelector('details').open = true;
        summary.focus({preventScroll: true});
        // Keep reorder buttons still for the next tap while the plan opens.
        summary.scrollIntoView({block: 'start', behavior: 'instant'});
    };
    const indexOf = path => stops.findIndex(stop => stop.path === path);
    const announce = message => { status.textContent = message; };
    const unavailable = () => {
        persistent = false;
        find('stop-storage').textContent = 'Browser storage is unavailable. Download your guide before leaving this page.';
    };
    function save() {
        if (!persistent) return;
        try {
            if (stops.length) localStorage.setItem(key, JSON.stringify(stops));
            else localStorage.removeItem(key);
        } catch { unavailable(); }
    }
    function load() {
        let stored;
        try { stored = localStorage.getItem(key); } catch { unavailable(); return; }
        let values = [];
        try { values = JSON.parse(stored || '[]'); } catch { /* Ignore a damaged local plan. */ }
        const valid = new Map();
        if (Array.isArray(values)) {
            for (const value of values.slice(0, limit)) {
                const item = publicStop(value);
                if (!item) continue;
                // A second tab can still be showing an older version of this same event.
                // Only advance its snapshot to avoid bouncing stale data between tabs.
                const fresh = current.get(item.path);
                valid.set(item.path, fresh && fresh.listed > item.listed ? fresh : item);
            }
        }
        stops = [...valid.values()];
        if (stored && stored !== JSON.stringify(stops)) save();
    }

    function drawPins(fit) {
        map.clearStops();
        const pins = new Map();
        stops.forEach((stop, index) => {
            if (!stop.point) return;
            const coords = stop.point.join(',');
            if (!pins.has(coords)) pins.set(coords, []);
            pins.get(coords).push({stop, number: index + 1});
        });
        if (!pins.size) {
            plotted = false;
            return;
        }
        for (const group of pins.values()) {
            const {stop, number} = group[0];
            const title = group.map(item => 'Stop ' + item.number + ' · ' + item.stop.title).join(', ');
            const popup = node('div', '', 'market-map-popup');
            for (const item of group) {
                const link = eventLink(item.stop);
                link.textContent = item.number + '. ' + link.textContent + ' · ' + item.stop.when;
                popup.append(link);
            }
            popup.append(action('View plan', 'View plan', openPlan));
            map.stop(stop.point, title, String(number) + (group.length > 1 ? '+' : ''), popup);
        }
        plotted = true;
        if (!fit) return;
        map.fit(stops.filter(stop => stop.point).map(stop => stop.point), 14);
        const canvas = map.canvas;
        canvas.focus({preventScroll:true});
        canvas.scrollIntoView({block:'center'});
        const missing = stops.filter(stop => !stop.point).length;
        root.querySelector('[data-map-status]').textContent = 'Numbered pins follow your plan. A plus marks a shared location.'
            + (missing ? ' ' + missing + ' without a map pin. Use the address in your plan.' : '');
    }

    function move(position, offset) {
        const destination = position + offset;
        const [item] = stops.splice(position, 1);
        stops.splice(destination, 0, item);
        update(item.title + ' moved to stop ' + (destination + 1) + '.');
        list.children[destination].querySelector('a').focus();
    }
    function toggle(stop, fromPlan = false) {
        const position = indexOf(stop.path);
        if (position >= 0) {
            stops.splice(position, 1);
            update('Removed ' + stop.title + '.');
            if (fromPlan) (list.children[Math.min(position, stops.length - 1)]?.querySelector('a') ?? summary).focus();
        } else if (stops.length < limit && stop.ends > Date.now()) {
            stops.push(stop);
            update('Added ' + stop.title + ' as stop ' + stops.length + '.');
        } else {
            openPlan();
            announce(stops.length >= limit ? 'A plan holds 24 stops. Remove one before adding another.' : 'This market has ended.');
        }
    }
    function update(message) {
        if (message) save();
        announce(message || '');
        manual.hidden = true;
        list.replaceChildren();
        find('stop-count').textContent = stops.length + (stops.length === 1 ? ' stop' : ' stops');
        find('no-stops').hidden = stops.length > 0;
        find('stop-actions').hidden = !stops.length;
        find('fit-stops').hidden = !stops.some(stop => stop.point);
        if (stops.length) find('stop-age').textContent = 'Oldest listing check ' + dateLabel(Math.min(...stops.map(s => s.listed))) + '. ' + notice;
        for (const [stop, buttons] of controls) {
            const selected = indexOf(stop.path) >= 0;
            for (const {button, view} of buttons) {
                const text = selected ? 'Remove stop' : 'Add stop';
                button.textContent = text;
                button.setAttribute('aria-label', text + ' · ' + stop.title + ' · ' + stop.when);
                button.setAttribute('aria-pressed', String(selected));
                view.hidden = !selected;
            }
        }
        stops.forEach((stop, i) => {
            const row = node('li');
            const info = node('div');
            const title = node('strong');
            title.append(eventLink(stop));
            const directions = node('a', 'Directions', 'text-link');
            directions.href = 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(stop.address);
            directions.rel = 'external noopener noreferrer';
            directions.target = '_blank';
            directions.setAttribute('aria-label', 'Directions to ' + stop.title);
            info.append(title, node('p', stop.when), node('p', stop.address), directions);
            const tools = node('div', '', 'stop-tools');
            const earlier = action('Earlier', 'Move ' + stop.title + ' earlier', () => move(i, -1));
            const later = action('Later', 'Move ' + stop.title + ' later', () => move(i, 1));
            earlier.disabled = i === 0;
            later.disabled = i === stops.length - 1;
            if (stops.length > 1) tools.append(earlier, later);
            tools.append(action('Remove', 'Remove ' + stop.title + ' from plan', () => toggle(stop, true)));
            row.append(node('span', String(i + 1)), info, tools);
            list.append(row);
        });
        if (plotted) drawPins(false);
    }

    function guide() {
        return [
            (basket ? 'Maker & Basket' : 'Markets & Makers') + ' · My stops',
            'Prepared ' + dateLabel(Date.now()) + '. ' + notice,
            ...stops.map((stop, i) => [
                (i + 1) + '. ' + stop.title, stop.when, stop.address,
                location.origin + stop.path, 'Listing checked ' + dateLabel(stop.listed),
            ].join('\n')),
        ].join('\n\n');
    }
    find('save-stops').addEventListener('click', () => {
        const url = URL.createObjectURL(new Blob([guide()], {type: 'text/plain;charset=utf-8'}));
        const download = node('a');
        download.download = basket ? 'Maker-and-Basket-stops.txt' : 'Markets-and-Makers-stops.txt';
        download.href = url;
        download.click();
        setTimeout(() => URL.revokeObjectURL(url), 30000);
    });
    find('copy-stops').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(guide());
            announce('Plan copied.');
        } catch {
            manual.hidden = false;
            const field = manual.querySelector('textarea');
            field.value = guide();
            field.focus();
            field.select();
        }
    });
    if (typeof navigator.share === 'function') {
        find('share-stops').hidden = false;
        find('share-stops').addEventListener('click', async () => {
            try { await navigator.share({title: 'My market stops', text: guide()}); }
            catch (error) { if (error.name !== 'AbortError') announce('Sharing is unavailable. Copy the plan instead.'); }
        });
    }
    find('fit-stops').addEventListener('click', async () => {
        const active = await showMap();
        if (active) {
            map = active;
            drawPins(true);
        }
    });
    root.querySelector('[data-fit-events]').addEventListener('click', () => { plotted = false; map?.clearStops(); });

    function wire(stop, button, view) {
        controls.get(stop).push({button, view});
        button.hidden = false;
        button.addEventListener('click', () => toggle(stop));
        view.addEventListener('click', openPlan);
    }
    const cards = new Map();
    for (const card of root.querySelectorAll('[data-market-card]')) {
        const stop = stopFromCard(card, Date.parse(planner.dataset.listedAt));
        if (!stop) continue;
        current.set(stop.path, stop);
        cards.set(card, stop);
        controls.set(stop, []);
        wire(stop, card.querySelector('[data-add-stop]'), card.querySelector('[data-open-stops]'));
    }
    const refresh = () => { load(); update(); };
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
    window.addEventListener('storage', event => { if (event.key === key || !event.key) refresh(); });
    planner.hidden = false;
    return {
        ready: refresh,
        popup(card, popup) {
            const stop = cards.get(card);
            if (!stop) return;
            const group = node('div', '', 'stop-tools');
            const button = node('button');
            const view = node('button', 'View plan');
            button.type = view.type = 'button';
            wire(stop, button, view);
            group.append(button, view);
            popup.append(group);
        },
    };
}
