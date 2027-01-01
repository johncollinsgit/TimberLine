import 'leaflet/dist/leaflet.css';
import {createMarketMap} from './marketplace-map-provider.js';

export async function openMap(root, filter, visit, range) {
    const canvas = root.querySelector('[data-canvas]'), status = root.querySelector('[data-map-status]');
    const area = root.querySelector('[data-area]'), geocode = root.querySelector('[data-geocode]');
    const map = await createMarketMap(root, canvas, status);
    area.disabled = false;
    area.onclick = () => filter({bounds:map.bounds()});
    if (map.geocode) {
        geocode.hidden = false;
        geocode.onsubmit = async e => {
            e.preventDefault();
            const field = geocode.querySelector('input');
            const text = field.value.trim();
            if (!text) return;
            const button = geocode.querySelector('button');
            button.disabled = true;
            status.textContent = 'Finding location…';
            try {
                const result = await map.geocode(text);
                if (field.value.trim() !== text || !map.canvas.offsetWidth) return;
                filter({spot:result.point, label:result.address});
                status.textContent = result.address;
            } catch {
                status.textContent = 'No match. Try a city and state or a ZIP code.';
            } finally {
                button.disabled = false;
            }
        };
    }
    const foothills = [[34.39,-84.39],[35.87,-81.62]];
    let previous = '', current = [];
    const street = i => i.card.querySelector('[data-venue]').textContent;
    function openLocations(group) {
        const first = group[0];
        const shared = group.every(i => i.point.join() === first.point.join());
        const modal = document.createElement('dialog');
        modal.className = 'ed-location-sheet';
        const header = document.createElement('header');
        const title = document.createElement('h2');
        title.id = 'ed-venue-name';
        title.textContent = shared ? street(first) : 'Events near ' + first.place;
        modal.setAttribute('aria-labelledby', title.id);
        const dismiss = document.createElement('button');
        dismiss.type = 'button';
        dismiss.setAttribute('aria-label','Close location');
        dismiss.textContent = '×';
        const close = () => {modal.close(); modal.remove();};
        dismiss.onclick = close;
        modal.oncancel = () => modal.remove();
        modal.onclick = e => {
            if (e.target !== modal) return;
            const r = modal.getBoundingClientRect();
            if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) close();
        };
        header.append(title,dismiss);
        const bar = document.createElement('div');
        bar.textContent = group.length + ' events';
        if (!shared) {
            const zoom = document.createElement('button');
            zoom.type = 'button';
            zoom.textContent = 'Zoom to venues';
            zoom.onclick = () => {close(); map.fit(group.map(i => i.point),17);};
            bar.append(zoom);
        }
        const panel = document.createElement('div');
        panel.className = 'ed-map-popup';
        for (const item of group) {
            const button = document.createElement('button');
            button.type = 'button';
            const picture = item.el.querySelector('.ed-frame').cloneNode(true);
            const copy = document.createElement('span'), name = document.createElement('b');
            const date = document.createElement('small'), cost = document.createElement('small');
            name.textContent = item.name;
            date.textContent = item.pending.length ? 'Date pending · Last held ' + range(item.choice.start, item.choice.end, true)
                : range(item.choice.start, item.choice.end, true)
                    + (item.choice.estimate ? ' · Estimated' : item.choice.tentative ? ' · Tentative' : item.choice.end < root.dataset.today ? ' · Past' : '');
            cost.textContent = item.info.querySelector('.ed-metrics b').textContent;
            copy.append(date,name);
            if (!shared) {
                const address = document.createElement('span');
                address.textContent = street(item);
                copy.append(address);
            }
            copy.append(cost);
            button.append(picture,copy);
            button.onclick = () => {close(); visit(item);};
            panel.append(button);
        }
        modal.append(header,bar,panel);
        root.append(modal);
        modal.showModal();
    }
    function pins() {
        map.clearPins();
        const zoom = map.zoom() ?? 8;
        const perDegree = 256 * 2 ** zoom / 360;
        const groups = [];
        for (const item of current) {
            // At regional scale a single pin exposes every venue under its touch target.
            const [lat,lng] = item.point;
            const hit = groups.find(([other]) => {
                const dx = (other.point[1]-lng) * perDegree;
                const dy = (other.point[0]-lat) * perDegree / Math.cos(lat * Math.PI / 180);
                return Math.hypot(dx,dy) < (canvas.clientWidth < 500 ? 33 : 26);
            });
            if (hit) hit.push(item);
            else groups.push([item]);
        }
        for (const group of groups) {
            const first = group[0], shared = group.every(i => i.point.join() === first.point.join());
            const label = group.length === 1 ? first.name + ' · ' + street(first)
                : group.length + (shared ? ' events at ' + street(first) : ' events near ' + first.place);
            map.pin(first.point,label,'',null,() => group.length === 1 ? visit(first) : openLocations(group));
        }
    }
    map.onZoom(pins);
    return function draw(items, region) {
        map.resize();
        const home = !region.spot && !region.bounds && items.length === root.querySelectorAll('[data-key]').length;
        const signature = JSON.stringify([home,items.map(i => [i.card.dataset.key,i.choice.start]),region]);
        if (signature === previous) return;
        previous = signature;
        current = items.filter(item => item.point);
        if (home) {
            map.fit(canvas.clientWidth < 500 ? [[34.52,-84.17],[35.78,-82.11]] : foothills,10);
        } else if (!region.bounds && (current.length || region.spot)) {
            const points = current.map(i => i.point);
            if (region.spot && !current.length) points.push(region.spot);
            map.fit(points,15);
        }
        pins();
    };
}
