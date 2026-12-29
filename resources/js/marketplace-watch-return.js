import {validWatchOrigin, watchArrival} from './marketplace-product-return.js';

// A transient hand-off within this tab. Never store feed content or viewing progress.
const key = 'mm.watch.place.v1';
const ordinary = event => !event.defaultPrevented && !event.button && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;
const storyPage = path => /^\/community\/posts\/[1-9]\d*$/.test(path);
const circlePage = path => /^\/community\/network\/circles\/[1-9]\d*$/.test(path);
const sourcePage = url => url.pathname === '/' || circlePage(url.pathname) || url.pathname === '/stories' || storyPage(url.pathname) || (url.pathname === '/watch'
    && (url.searchParams.get('format') !== 'short' || url.searchParams.has('q')));
const viewer = url => /^\/watch\/(?:[1-9]\d*|clips)$/.test(url.pathname)
    || (url.pathname === '/watch' && !sourcePage(url));

function store(record) {
    try { sessionStorage.setItem(key, JSON.stringify({...record, at: Date.now()})); }
    catch { /* Browser history still has the card anchor. */ }
}

function take() {
    try {
        const item = JSON.parse(sessionStorage.getItem(key));
        sessionStorage.removeItem(key);
        if (Number.isFinite(item?.at) && Math.abs(Date.now() - item.at) < 60_000) return item;
    } catch { /* Storage is optional. */ }
}

function remember(root) {
    root.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!ordinary(event) || !link || link.target || link.hasAttribute('download')) return;
        const target = new URL(link.href);
        if (target.origin !== location.origin || !viewer(target)) {
            if (history.state?.watchPlace) {
                const {watchPlace, ...state} = history.state;
                try { history.replaceState(state, ''); } catch { /* Native Back still works. */ }
            }
            return;
        }
        const card = link.closest('[data-watch-card][id], .story-video[id], #watch-shorts');
        if (!card) return;
        const source = new URL(location.href);
        source.hash = card.id;
        // A Community post can have arrived in a later page of the endless feed.
        const page = card.dataset.feedPage || root.dataset.feedPage;
        if (page === '1') source.searchParams.delete('posts');
        else if (page) source.searchParams.set('posts', page);
        const cursor = card.dataset.feedCursor ?? root.dataset.feedCursor;
        if (cursor) source.searchParams.set('after', cursor);
        else if (page) source.searchParams.delete('after');
        const place = {id: card.id, top: card.getBoundingClientRect().top, left: card.closest('.cinema-rail')?.scrollLeft};
        try {
            history.replaceState({...history.state, watchPlace: place}, '', source);
            history.scrollRestoration = 'manual';
        } catch { /* Native Back still works. */ }
        store({place, path: source.pathname, page, cursor, target: target.pathname + target.search});
    });

    // Native traversal keeps history.state. Older WebKit may have followed a real anchor instead.
    const saved = take();
    let clearAnchorMargin;
    function restore() {
        const place = history.state?.watchPlace ?? (saved?.restore === location.pathname ? saved.place : null);
        if (!place || location.hash !== '#' + place.id || !Number.isFinite(place.top)) return;
        const card = document.getElementById(place.id);
        if (!card || !root.contains(card)) return;
        if (saved?.restore === '/stories' && place === saved.place && place.top >= 0) {
            // WebKit can apply the fragment after pageshow on a fresh return.
            // Give that native scroll the same offset until the viewer interacts.
            clearAnchorMargin?.();
            const margin = card.style.scrollMarginTop;
            const scrollPadding = parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0;
            card.style.scrollMarginTop = (place.top - scrollPadding) + 'px';
            const cleanup = new AbortController();
            const clearMargin = clearAnchorMargin = () => {
                card.style.scrollMarginTop = margin;
                cleanup.abort();
                clearAnchorMargin = null;
            };
            for (const event of ['pointerdown', 'touchstart', 'wheel', 'keydown', 'pagehide']) {
                window.addEventListener(event, clearMargin, {signal: cleanup.signal, passive: true, capture: true});
            }
        }
        requestAnimationFrame(() => requestAnimationFrame(() => {
            const rail = card.closest('.cinema-rail');
            if (rail && Number.isFinite(place.left)) rail.scrollLeft = place.left;
            window.scrollBy({top: card.getBoundingClientRect().top - place.top, behavior: 'instant'});
            history.scrollRestoration = 'auto';
        }));
    }
    window.addEventListener('pageshow', restore);
    if (document.readyState === 'complete') restore();
}

function back(link) {
    const arrival = take();
    // A product round trip can reload the player after the one-use arrival was consumed.
    const stored = history.state?.watchOrigin;
    const returning = performance.getEntriesByType('navigation')[0]?.type === 'back_forward';
    const viaLogin = document.querySelector('[data-clips]') ? watchArrival().playback?.origin : null;
    const prior = returning && validWatchOrigin(stored?.path) ? stored
        : validWatchOrigin(viaLogin?.path) ? viaLogin : null;
    const fromCard = arrival?.target === location.pathname + location.search && arrival.place ? arrival.path : null;
    if (!prior && !document.referrer && !fromCard) return;
    const source = new URL(prior?.path || document.referrer || fromCard, location.href);
    const film = /^\/watch\/[1-9]\d*$/.test(source.pathname) && document.querySelector('[data-clips]')
        && (prior || (arrival?.film && arrival.path === source.pathname && arrival.target === location.pathname + location.search));
    if (source.origin !== location.origin || (!film && !sourcePage(source))) return;
    const community = source.pathname === '/stories';
    const story = storyPage(source.pathname);
    const place = prior?.place ?? (arrival?.path === source.pathname && arrival.target === location.pathname + location.search
        ? arrival.place : null);
    const home = source.pathname === '/';
    const circle = circlePage(source.pathname);
    if (home && !/^home-(?:clip|feature|thread)-[1-9]\d*$/.test(place?.id)) return;
    if (circle && !/^community-[1-9]\d*$/.test(place?.id)) return;
    if (!prior && community && place && arrival?.page) {
        if (arrival.page === '1') source.searchParams.delete('posts');
        else source.searchParams.set('posts', arrival.page);
        if (arrival.cursor) source.searchParams.set('after', arrival.cursor);
        else source.searchParams.delete('after');
    }
    const video = location.pathname.match(/^\/watch\/(\d+)$/)?.[1];
    if (place) source.hash = place.id;
    else if (!prior && !story && !film && video) source.hash = (community ? 'post-video-' : 'watch-card-') + video;
    if (!prior || viaLogin) {
        const watchOrigin = {path: source.pathname + source.search + source.hash, place};
        try { history.replaceState({...history.state, watchOrigin}, ''); } catch { /* Native Back still works. */ }
    }
    link.href = source.href;
    link.title = home ? 'Back to Home' : circle ? 'Back to Circle'
        : film ? 'Back to video' : story ? 'Back to post' : community ? 'Back to Community' : 'Back to Watch';
    link.setAttribute('aria-label', link.title);
    link.addEventListener('click', event => {
        if (!ordinary(event)) return;
        // A same-site referrer cannot by itself prove where history.back() will go.
        const nav = window.navigation;
        const previous = nav?.entries()[nav.currentEntry?.index - 1];
        if (previous?.url === source.href) {
            event.preventDefault();
            history.back();
        } else if (place) {
            store({restore: source.pathname, place});
        }
    });
}

export function mountWatchReturn() {
    if (!document.documentElement.hasAttribute('data-basket-preview')) return;
    const root = document.querySelector('[data-watch-index], #feed.stories-stream, [data-watch-story], [data-watch-home], .network-circle');
    const link = document.querySelector('[data-watch-back]');
    if (root) remember(root);
    if (link) back(link);
    document.querySelector('.watch-maker-clips')?.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!ordinary(event) || !link || link.target || link.origin !== location.origin) return;
        store({film:true, path:location.pathname, target:link.pathname + link.search});
    });
}
