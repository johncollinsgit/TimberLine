import {leavingClip, returningFromItem} from './marketplace-product-return.js';
// A maker's timed tag wins over a whole-video tag. Later, overlapping
// moments take priority. Untimed products remain available in the shop.
export function productAt(cues, seconds, duration) {
    let chosen;
    for (const cue of cues) {
        const start = cue.start == null ? (cue.end == null ? Math.min(2, duration / 4) : 0) : Number(cue.start);
        const end = cue.end == null ? start + 4 : Number(cue.end);
        if (seconds < start || seconds >= end || seconds >= duration) continue;
        if (!chosen || (cue.start != null && (chosen.start == null || Number(cue.start) > Number(chosen.start)))) chosen = cue;
    }
    return chosen;
}

export function bindProductTag(frame, open) {
    const tag = frame.querySelector('[data-clip-cues]');
    if (!tag) return;
    const cues = JSON.parse(tag.dataset.clipCues);
    const image = tag.querySelector('img');
    let selected;
    const sync = ({target:video}) => {
        if (!video.matches('video[data-watch-player]')) return;
        const cue = productAt(cues, video.currentTime, video.duration);
        if (selected === cue) return;
        selected = cue;
        tag.inert = !cue;
        if (!cue) return;
        tag.querySelector('span').textContent = cue.name;
        tag.querySelector('strong').textContent = cue.price || '';
        image.hidden = !cue.image;
        if (cue.image) image.src = cue.image;
    };
    image.onerror = () => { image.hidden = true; };
    for (const event of ['timeupdate', 'loadedmetadata', 'seeked']) frame.addEventListener(event, sync, true);
    tag.onclick = () => {
        if (!selected) return;
        const video = frame.querySelector('video[data-watch-player]');
        const playing = video && !video.paused;
        if (playing) video.pause();
        const sheet = open('shop', selected.id);
        sheet.toggleAttribute('data-resume-tag', playing);
        sheet.addEventListener('close', () => {
            sheet.removeAttribute('data-resume-tag');
            if (playing && frame.hasAttribute('data-current') && !document.hidden) video.play().catch(() => {});
        }, {once:true});
    };
}

// Use the exact reviewed option, not the first row returned by a shop.
// Other tagged sizes or scents of the same item stay within reach.
const closeShop = new WeakMap();

export async function openClipShop(sheet, id, returning = false) {
    closeShop.get(sheet)?.();
    const shop = sheet.querySelector('[data-clip-shop-url]');
    if (!shop) return;
    const items = shop.querySelector('[data-clip-shop-items]');
    const focus = id && 'watch-product-' + id;
    const request = new AbortController();
    const {signal} = request;
    const display = () => {
        if (!focus) return;
        const selected = items.querySelector('#' + focus);
        const label = selected?.querySelector('strong')?.textContent;
        if (!label) {
            const shopLink = shop.querySelector('.clip-shop-maker')?.cloneNode(true);
            items.textContent = 'This option is no longer available.';
            if (shopLink) items.append(shopLink);
            return;
        }
        for (const row of items.querySelectorAll('[data-clip-product]')) {
            row.hidden = row.querySelector('strong')?.textContent !== label;
        }
        items.prepend(selected);
        selected.querySelector('button,a')?.focus({preventScroll:true});
        sheet.scrollTop = 0;
    };
    sheet.classList.toggle('clip-spotlight', Boolean(id));
    const original = items.cloneNode(true);
    const clear = () => {
        request.abort();
        items.replaceWith(original);
        sheet.classList.remove('clip-spotlight');
        sheet.removeEventListener('close', clear);
        closeShop.delete(sheet);
    };
    closeShop.set(sheet, clear);
    sheet.addEventListener('close', clear, {once:true});
    // On Back, never show the original page's old prices or a stale save button.
    if (returning || !items.childElementCount) items.textContent = 'Checking products and dates…';
    else display();
    try {
        const response = await fetch(shop.dataset.clipShopUrl, {
            signal, mode:'same-origin', cache:'no-store', headers:{Accept:'application/json'},
        });
        if (!response.ok) throw new Error();
        const {html} = await response.json();
        if (signal.aborted || !sheet.open) return;
        const active = items.contains(document.activeElement) ? document.activeElement.closest('[id]')?.id : null;
        items.innerHTML = html;
        const linked = new Set([...shop.querySelectorAll(':scope > a')].map(a => a.href));
        items.querySelectorAll('a').forEach(a => { if (linked.has(a.href)) a.remove(); });
        items.querySelectorAll('h3').forEach(h => { if (!h.nextElementSibling) h.remove(); });
        if (focus) display();
        else if (active) items.querySelector('#'+active)?.focus();
    } catch {
        if (signal.aborted || items.childElementCount) return;
        items.textContent = 'Couldn’t refresh this shop. ';
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'button compact secondary';
        retry.textContent = 'Try again';
        retry.onclick = () => openClipShop(sheet, id, true);
        items.append(retry);
    }
}

// Use browser history for Back and a short-lived handoff for sign-in. A share link,
// a new edition or a different clip must never inherit a previous viewer's selection.
export function rememberClipProduct(root) {
    const remember = event => {
        const trigger = event.target.closest('[data-clip-product] a[href], [data-clip-product] form:not([data-clip-choice])');
        if (!trigger || event.defaultPrevented || trigger.target) return;
        if (event.type === 'click' && (trigger.tagName !== 'A' || event.button || event.ctrlKey || event.shiftKey || event.altKey || event.metaKey)) return;
        const frame = trigger.closest('[data-current]');
        const video = frame?.querySelector('video[data-watch-player]');
        if (!frame) return;
        const clipProduct = {
            clip: frame.dataset.clipId, edition: frame.dataset.clipEdition,
            tag: trigger.closest('[data-clip-product]').id.replace('watch-product-', ''),
            time: video?.currentTime || 0,
            resume: Boolean(video && !video.paused) || trigger.closest('dialog').hasAttribute('data-resume-tag'),
        };
        if (trigger.tagName === 'A') leavingClip(trigger, clipProduct);
        try { history.replaceState({...history.state, clipProduct}, ''); } catch { /* Optional on restricted browsers. */ }
    };
    root.addEventListener('click', remember);
    root.addEventListener('submit', remember);
}

export function takeClipProduct(frame, cached = false) {
    const {clipProduct: stored, ...state} = history.state || {};
    const back = cached || performance.getEntriesByType('navigation')[0]?.type === 'back_forward';
    const clipProduct = back ? stored : returningFromItem();
    if (stored) {
        try { history.replaceState(state, ''); } catch { /* Ignore unavailable history. */ }
    }
    if (!clipProduct || clipProduct.clip !== frame.dataset.clipId || clipProduct.edition !== frame.dataset.clipEdition
        || !/^[1-9]\d*$/.test(clipProduct.tag) || !Number.isFinite(clipProduct.time) || clipProduct.time < 0) return null;
    return clipProduct;
}
