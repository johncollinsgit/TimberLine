import L from 'leaflet';
import {attachMarketStops} from './marketplace-stops.js';
import { MarkerClusterGroup } from 'leaflet.markercluster';
import 'leaflet/dist/leaflet.css';
import '../css/marketplace-map.css';

const directory = document.querySelector('[data-market-directory]');
if (directory) initializeDirectory(directory);
document.querySelectorAll('[data-product-markets]').forEach(initializeProductMarkets);

function initializeProductMarkets(root) {
    const canvas = root.querySelector('[data-product-market-map]');
    if (!canvas) return;

    const cards = [...root.querySelectorAll('[data-product-market][data-lat][data-lng]')];
    if (!cards.length) {
        canvas.hidden = true;
        root.classList.add('product-markets-without-map');
        return;
    }

    const map = L.map(canvas, {scrollWheelZoom: false, minZoom: 3, maxZoom: 19})
        .setView([34.85, -82.36], 9);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        referrerPolicy: 'origin',
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);

    const groups = new Map();
    for (const card of cards) {
        const key = card.dataset.lat + ',' + card.dataset.lng;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(card);
    }

    for (const items of groups.values()) {
        const position = [Number(items[0].dataset.lat), Number(items[0].dataset.lng)];
        const label = items.length === 1 ? 'Market' : items.length + ' dates';
        const marker = L.marker(position, {
            icon: L.divIcon({className: 'market-pin', html: label, iconSize: [items.length === 1 ? 72 : 80, 32], iconAnchor: [40, 32]}),
            title: items[0].querySelector('[data-market-link]').textContent,
        }).addTo(map);
        const popup = document.createElement('div');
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
                map.panTo(position);
                marker.openPopup();
                canvas.scrollIntoView({block: 'nearest', behavior: 'smooth'});
            });
        }
        marker.bindPopup(popup);
        marker.on('click', () => {
            root.querySelector('.product-market-card.is-selected')?.classList.remove('is-selected');
            items[0].classList.add('is-selected');
        });
    }

    map.fitBounds(L.latLngBounds(cards.map(card => [Number(card.dataset.lat), Number(card.dataset.lng)])),
        {padding: [35, 35], maxZoom: 11, animate: false});
    map.invalidateSize();
}

function initializeDirectory(root) {
    const panel = root.querySelector('.market-map-panel');
    const canvas = root.querySelector('[data-market-map]');
    const status = root.querySelector('[data-map-status]');
    const listButton = root.querySelector('[data-list-view]');
    const mapButton = root.querySelector('[data-map-view]');
    const mobile = matchMedia('(max-width: 760px)');
    const cards = [...root.querySelectorAll('[data-market-card][data-lat][data-lng]')];
    const groups = new Map();
    const params = new URLSearchParams(location.search);
    panel.hidden = false;
    // Size the desktop grid before Leaflet computes its center and zoom.
    // On phones the map is initialized while visible, then hidden for List.
    if (!mobile.matches) root.classList.add('map-ready');
    const map = L.map(canvas, { scrollWheelZoom: false, minZoom: 3, maxZoom: 19, maxBounds: [[-85, -180], [85, 180]], maxBoundsViscosity: 1 })
        .setView([34.85, -82.36], 9);
    if (params.has('south')) {
        map.fitBounds([[Number(params.get('south')), Number(params.get('west'))], [Number(params.get('north')), Number(params.get('east'))]], {animate: false});
    } else if ((params.has('q') || params.get('area') === 'all') && cards.length) {
        map.fitBounds(L.latLngBounds(cards.map(card => [Number(card.dataset.lat), Number(card.dataset.lng)])), {maxZoom: 11, padding: [24, 24], animate: false});
    } else {
        const bounds = JSON.parse(root.dataset.defaultBounds);
        map.fitBounds([[bounds.south, bounds.west], [bounds.north, bounds.east]], {padding: [24, 24], animate: false});
    }
    const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, referrerPolicy: 'origin',
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);
    tiles.on('tileerror', () => { status.textContent = 'Some map tiles could not load. Event addresses are available in the list.'; });
    for (const card of cards) {
        const key = card.dataset.lat + ',' + card.dataset.lng;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(card);
    }
    function selectCard(card) {
        root.querySelector('.is-selected')?.classList.remove('is-selected');
        card.classList.add('is-selected');
    }
    function changeView(showMap) {
        root.classList.toggle('show-map', showMap);
        listButton.setAttribute('aria-pressed', String(!showMap));
        mapButton.setAttribute('aria-pressed', String(showMap));
        map.invalidateSize();
    }
    const planner = attachMarketStops(root, L, map, () => changeView(true));
    const fit = root.querySelector('[data-fit-events]');
    fit.hidden = !cards.length;
    fit.addEventListener('click', () => {
        map.closePopup();
        map.fitBounds(L.latLngBounds(cards.map(card => [Number(card.dataset.lat), Number(card.dataset.lng)])), {
            padding: [40, 56], maxZoom: 13, animate: !matchMedia('(prefers-reduced-motion: reduce)').matches,
        });
        status.textContent = groups.size + (groups.size === 1 ? ' location' : ' locations') + ' on this page. Select a pin to see its dates.';
    });
    const locations = new MarkerClusterGroup({
        maxClusterRadius: 90,
        showCoverageOnHover: false,
        animate: false,
        iconCreateFunction: cluster => L.divIcon({
            className: 'market-pin market-cluster',
            html: cluster.getChildCount() + ' locations',
            iconSize: [88, 40], iconAnchor: [44, 20],
        }),
    }).addTo(map);
    for (const items of groups.values()) {
        const first = items[0];
        const position = [Number(first.dataset.lat), Number(first.dataset.lng)];
        const range = first.dataset.range;
        const label = items.length === 1 ? (range || '1 date') : items.length + ' dates';
        const title = first.querySelector('[data-event-link]').textContent;
        const marker = L.marker(position, {
            icon: L.divIcon({className: 'market-pin', html: label, iconSize: [range && items.length === 1 ? 122 : 64, 32], iconAnchor: [range && items.length === 1 ? 61 : 32, 32]}),
            title: title + ' · ' + label, alt: title + ' · ' + label,
        }).addTo(locations);
        const popup = document.createElement('div');
        popup.className = 'market-map-popup';
        const cover = first.querySelector('.event-photo');
        if (cover && !cover.classList.contains('event-photo-artwork')) popup.append(cover.cloneNode(true));
        for (const card of items) {
            const source = card.querySelector('[data-event-link]');
            const link = document.createElement('a');
            link.href = source.href;
            link.textContent = source.textContent + ' · ' + card.querySelector('[data-date]').textContent;
            popup.append(link);
            const highlight = enabled => locations.getVisibleParent(marker)?.getElement()?.classList.toggle('market-pin-active', enabled);
            card.addEventListener('pointerenter', () => highlight(true));
            card.addEventListener('pointerleave', () => highlight(false));
            card.addEventListener('focusin', () => highlight(true));
            card.addEventListener('focusout', () => highlight(false));
            const locate = card.querySelector('[data-locate]');
            locate.hidden = false;
            locate.addEventListener('click', () => {
                if (mobile.matches) changeView(true);
                locations.zoomToShowLayer(marker, () => {
                    map.panTo(position);
                    marker.openPopup();
                    selectCard(card);
                    marker.getElement()?.focus({ preventScroll: true });
                });
            });
            const showCard = document.createElement('button');
            showCard.type = 'button';
            showCard.textContent = 'Show in list';
            showCard.setAttribute('aria-label', 'Show ' + link.textContent + ' in the list');
            showCard.addEventListener('click', () => {
                if (mobile.matches) changeView(false);
                selectCard(card);
                source.focus();
                card.scrollIntoView({ block: 'center' });
            });
            popup.append(showCard);
            planner?.popup(card, popup);
        }
        marker.bindPopup(popup, {maxHeight: 280});
        marker.on('click', () => selectCard(first));
    }
    root.classList.add('map-ready');
    planner?.ready();
    root.querySelector('.map-switch').hidden = false;
    listButton.addEventListener('click', () => changeView(false));
    mapButton.addEventListener('click', () => changeView(true));
    mobile.addEventListener('change', () => map.invalidateSize());
    map.invalidateSize();
    root.querySelector('[data-search-area]').addEventListener('click', () => {
        const bounds = map.getBounds();
        const url = new URL(location.href);
        url.searchParams.delete('page');
        url.searchParams.delete('market');
        url.searchParams.delete('area');
        const limit = (value, max) => Math.min(max, Math.max(-max, value)).toFixed(6);
        for (const [key, value] of Object.entries({
            south: limit(bounds.getSouth(), 90), north: limit(bounds.getNorth(), 90),
            west: limit(bounds.getWest(), 180), east: limit(bounds.getEast(), 180),
        })) url.searchParams.set(key, value);
        location.assign(url.href);
    });
}
