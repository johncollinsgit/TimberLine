import {attachMarketStops} from './marketplace-stops.js';
import 'leaflet/dist/leaflet.css';
import '../css/marketplace-map.css';

import {createMarketMap, nearby, venueEditor, searchArea} from './marketplace-map-provider.js';

const directory = document.querySelector('[data-market-directory]');
if (directory) initializeDirectory(directory);
document.querySelectorAll('[data-product-markets]').forEach(initializeProductMarkets);
document.querySelectorAll('[data-location-editor]').forEach(venueEditor);

const eventMap = document.querySelector('html[data-basket-preview] [data-event-location]');
if (eventMap) initializeEventLocation(eventMap);

async function initializeEventLocation(root) {
    const point = [root.dataset.lat, root.dataset.lng].map(value => value?.trim() ? Number(value) : NaN);
    if (!point.every(Number.isFinite) || Math.abs(point[0]) > 85 || Math.abs(point[1]) > 180 || !point.some(Boolean)) return;

    const frame = root.querySelector('[data-event-frame]');
    const dialog = root.querySelector('dialog');
    const expand = root.querySelector('[data-event-expand]');
    const status = root.querySelector('[data-event-status]');
    const title = dialog.querySelector('h2').textContent;
    function unavailable() {
        if (dialog.open) dialog.close();
        frame.hidden = true;
        status.hidden = false;
    }

    // Use the same provider and one canvas at both sizes. Directions work without JavaScript or tiles.
    frame.hidden = false;
    try {
        const map = await createMarketMap(root, frame.querySelector('[data-event-canvas]'));
        const canvas = map.canvas;
        const full = dialog.querySelector('[data-event-full]');
        full.querySelectorAll('[data-map-step]').forEach(button => {
            button.addEventListener('click', () => map.step(Number(button.dataset.mapStep)));
        });
        full.querySelector('[data-map-center]').addEventListener('click', () => map.fit([point], 16));
        const popup = document.createElement('div');
        popup.className = 'market-map-popup';
        popup.textContent = title;
        popup.append(dialog.querySelector('a').cloneNode(true));

        function sizeMap(large) {
            (large ? full : frame).prepend(canvas);
            map.resize();
            map.fit([point], large ? 16 : 14);
        }
        function enlarge() {
            if (dialog.open || !dialog.showModal) return;
            dialog.showModal();
            sizeMap(true);
        }
        expand.addEventListener('click', enlarge);
        dialog.addEventListener('close', () => {
            sizeMap(false);
            if (!frame.hidden) expand.focus({preventScroll: true});
        });
        map.fit([point], 14);
        map.pin(point, title, 'Market', popup, enlarge);
        frame.removeAttribute('aria-busy');
        expand.hidden = !dialog.showModal;
        let checkTiles;
        canvas.addEventListener('error', event => {
            if (!event.target.classList?.contains('leaflet-tile')) return;
            // A single missing tile should not hide an otherwise usable map.
            clearTimeout(checkTiles);
            checkTiles = setTimeout(() => {
                if (!canvas.querySelector('.leaflet-tile-loaded')) unavailable();
            }, 1500);
        }, true);
    } catch {
        unavailable();
    }
}

async function initializeProductMarkets(root) {
    const canvas = root.querySelector('[data-product-market-map]');
    if (!canvas) return;

    const cards = [...root.querySelectorAll('[data-product-market][data-lat][data-lng]')];
    if (!cards.length) {
        canvas.hidden = true;
        root.classList.add('product-markets-without-map');
        return;
    }

    const map = await createMarketMap(root, canvas);

    const groups = new Map();
    for (const card of cards) {
        const key = card.dataset.lat + ',' + card.dataset.lng;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(card);
    }

    for (const items of groups.values()) {
        const position = [Number(items[0].dataset.lat), Number(items[0].dataset.lng)];
        const label = items.length === 1 ? 'Market' : items.length + ' dates';
        const popup = document.createElement('div');
        const marker = map.pin(position, items[0].querySelector('[data-market-link]').textContent, label, popup, () => {
            root.querySelector('.product-market-card.is-selected')?.classList.remove('is-selected');
            items[0].classList.add('is-selected');
        });
        popup.className = 'market-map-popup';
        for (const card of items) {
            const source = card.querySelector('[data-market-link]');
            const link = document.createElement('a');
            link.href = source.href;
            link.textContent = source.textContent + ' · ' + card.querySelector('time').textContent;
            popup.append(link);

            const button = card.querySelector('[data-show-market]');
            button.hidden = false;
            button.addEventListener('click', () => {
                root.querySelector('.product-market-card.is-selected')?.classList.remove('is-selected');
                card.classList.add('is-selected');
                marker.open();
                canvas.scrollIntoView({block: 'nearest', behavior: 'smooth'});
            });
        }
    }
    map.fit(cards.map(card => [Number(card.dataset.lat), Number(card.dataset.lng)]), 11);
}

function initializeDirectory(root) {
    const panel = root.querySelector('.market-map-panel');
    const canvas = root.querySelector('[data-market-map]');
    const status = root.querySelector('[data-map-status]');
    const listButton = root.querySelector('[data-list-view]');
    const mapButton = root.querySelector('[data-map-view]');
    const mobile = matchMedia('(max-width: 760px)');
    const cards = [...root.querySelectorAll('[data-market-card][data-lat][data-lng]')];
    const overview = document.documentElement.hasAttribute('data-basket-preview');
    if (overview) cards.push(...root.querySelectorAll('[data-extra-pin]'));
    const markers = new Map();
    const planner = attachMarketStops(root, () => changeView(true));
    const tools = root.querySelector('.market-map-tools');
    let pending;
    let selection = 0;

    // The list, Places and saved stops are usable without loading map tiles.
    nearby(root);
    planner?.ready();
    panel.hidden = false;
    root.classList.add('map-ready');
    root.querySelector('.map-switch').hidden = false;
    listButton.addEventListener('click', () => changeView(false));
    mapButton.addEventListener('click', () => changeView(true));
    window.addEventListener('hashchange', () => changeView(location.hash === '#map'));
    for (const card of cards) {
        const locate = card.querySelector('[data-locate]');
        if (!locate) continue;
        locate.hidden = false;
        locate.addEventListener('click', async () => {
            if (!await changeView(true)) return;
            markers.get(card).open();
            selectCard(card);
        });
    }
    if (location.hash === '#map') changeView(true);
    else if (overview && cards.length) changeView(true, true);

    function selectCard(card) {
        root.querySelector('.is-selected')?.classList.remove('is-selected');
        card.classList.add('is-selected');
    }
    async function changeView(showMap, initial = false) {
        root.classList.toggle('show-map', showMap);
        listButton.setAttribute('aria-pressed', String(!showMap));
        mapButton.setAttribute('aria-pressed', String(showMap));
        const form = root.querySelector('.market-discovery-search');
        const action = new URL(form.action);
        action.hash = showMap ? 'map' : '';
        form.action = action.href;
        const url = new URL(location.href);
        if (!initial && (showMap || url.hash === '#map')) {
            url.hash = action.hash;
            history.replaceState(history.state, '', url);
        }
        const request = ++selection;
        if (!showMap) return null;

        // Google defers tiles for offscreen canvases. Expose and position the
        // panel first, including when a visitor picked a card far down the list.
        if (!initial) panel.scrollIntoView({block: 'nearest'});
        pending ??= loadDirectoryMap();
        const map = await pending;
        if (request !== selection) return null;
        map.resize();
        return map;
    }

    async function loadDirectoryMap() {
        panel.setAttribute('aria-busy', 'true');
        tools.hidden = true;
        const map = await createMarketMap(root, canvas, status, true);
        const groups = new Map();
        const params = new URLSearchParams(location.search);
        if (params.has('south')) {
            map.fit([[Number(params.get('south')), Number(params.get('west'))], [Number(params.get('north')), Number(params.get('east'))]]);
        } else if ((overview || params.has('q') || params.get('area') === 'all' || params.has('maker') || params.has('market')) && cards.length) {
            map.fit(cards.map(card => [Number(card.dataset.lat), Number(card.dataset.lng)]), 11);
        } else {
            const bounds = JSON.parse(root.dataset.defaultBounds);
            map.fit([[bounds.south, bounds.west], [bounds.north, bounds.east]]);
        }
        for (const card of cards) {
            const key = card.dataset.lat + ',' + card.dataset.lng;
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(card);
        }
        const fit = root.querySelector('[data-fit-events]');
        fit.hidden = !cards.length;
        fit.addEventListener('click', () => {
            map.fit(cards.map(card => [Number(card.dataset.lat), Number(card.dataset.lng)]), 13);
            status.textContent = groups.size + (groups.size === 1 ? ' location' : ' locations') + (overview ? '. Select a pin for dates.' : ' on this page. Select a pin to see its dates.');
        });
        for (const items of groups.values()) {
            const first = items[0];
            const position = [Number(first.dataset.lat), Number(first.dataset.lng)];
            const range = first.dataset.range;
            const label = items.length === 1 ? (range || '1 date') : items.length + ' dates';
            const title = first.querySelector('[data-event-link]').textContent;
            const popup = document.createElement('div');
            const marker = map.pin(position, title + ' · ' + label, label, popup, () => selectCard(first));
            popup.className = 'market-map-popup';
            const cover = first.querySelector('.event-photo');
            if (cover && !cover.classList.contains('event-photo-artwork')) popup.append(cover.cloneNode(true));
            for (const card of items) {
                const source = card.querySelector('[data-event-link]');
                const link = document.createElement('a');
                link.href = source.href;
                link.textContent = source.textContent + ' · ' + card.querySelector('[data-date]').textContent;
                popup.append(link);
                if (card.hasAttribute('data-extra-pin')) continue;
                markers.set(card, marker);
                const showCard = document.createElement('button');
                showCard.type = 'button';
                showCard.textContent = 'Show in list';
                showCard.setAttribute('aria-label', 'Show ' + link.textContent + ' in the list');
                showCard.addEventListener('click', () => {
                    changeView(false);
                    selectCard(card);
                    source.focus();
                    card.scrollIntoView({ block: 'center' });
                });
                popup.append(showCard);
                planner?.popup(card, popup);
            }
        }
        mobile.addEventListener('change', () => map.resize());
        root.querySelector('[data-search-area]').addEventListener('click', () => {
            const bounds = map.bounds();
            if (bounds) searchArea(bounds);
        });
        // Set the saved state on newly mounted popup controls as well.
        planner?.ready();
        tools.hidden = false;
        panel.removeAttribute('aria-busy');
        return map;
    }
}
