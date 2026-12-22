// The sign-in detour crosses several history entries. Keep playback local to this tab.
// The only navigable address this helper creates is a public clip on this origin.
const key = 'marketplace:clip-to-item';

function put(value, seconds = 60) {
    try {
        sessionStorage.setItem(key, JSON.stringify({...value, expires: Date.now() + seconds * 1000}));
    } catch { /* The product and server-side sign-in still work without storage. */ }
}

function take(step) {
    try {
        const value = JSON.parse(sessionStorage.getItem(key));
        if (value?.step !== step) return;
        sessionStorage.removeItem(key);
        if (value.expires > Date.now() && /^[1-9]\d*$/.test(value.playback?.clip)) return value;
    } catch { /* Ignore expired or unavailable browser state. */ }
}

// Only retain public feed filters and the card's position across the account step.
function watchOrigin() {
    const origin = history.state?.watchOrigin;
    if (!origin?.path || !/^\/(?:stories|watch)(?:[?#]|$)/.test(origin.path)) return;
    const url = new URL(origin.path, location.href);
    for (const name of [...url.searchParams.keys()]) {
        if (!['posts','page','format','theme','playlist','maker','q','feed','tab','sort'].includes(name)) url.searchParams.delete(name);
    }
    return {path:url.pathname + url.search + url.hash, place:origin.place};
}

export function leavingClip(trigger, playback) {
    // Live items submit a form for a fresh availability check. This hint never directs the request.
    const target = trigger.href || trigger.dataset.clipDestination || trigger.action;
    const item = new URL(target, location.href);
    if (item.origin !== location.origin || !/^\/(?:products\/[^/]+|shop\/goods\/[^/]+\/[^/]+|shop\/store\/\d+|watch\/\d+\/products\/\d+)$/.test(item.pathname)) return;
    put({step:'product', path:item.pathname, playback:{...playback, origin:watchOrigin()}});
}

const sameTab = e => !(e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey);

export function productReturn(link) {
    const actions = document.getElementById('product-actions');
    const item = actions?.dataset.item;
    const ref = document.referrer && new URL(document.referrer);
    const direct = ref && ref.origin === location.origin && (
        /^\/watch\/(?:clips|[1-9]\d*)$/.test(ref.pathname)
        || (ref.pathname === '/watch' && ref.searchParams.get('format') === 'short' && !ref.searchParams.has('q'))
    );
    let playback;
    if (direct) {
        const visit = take('product');
        if (visit?.path === location.pathname) playback = visit.playback;
        // Switching a store option replaces the whole product, including its login link.
        if (playback) document.addEventListener('click', event => {
            if (!sameTab(event)) return;
            const login = event.target.closest('#product-actions [data-item-login]');
            const current = login?.closest('#product-actions').dataset.item;
            if (current) put({step:'login', item:current, playback}, 1200);
        });
    } else if (location.hash === '#product-actions' && actions?.querySelector('[data-product-choice]')) {
        const visit = take('login');
        if (visit?.item === item) playback = visit.playback;
    }
    if (!direct && !playback) return;
    link.hidden = false;
    link.textContent = 'Back to video';
    link.classList.add('button', 'compact', 'secondary');
    link.href = direct ? ref.href : '/watch/' + playback.clip;
    link.addEventListener('click', event => {
        if (!sameTab(event)) return;
        const nav = window.navigation;
        const previous = nav?.entries()[nav.currentEntry?.index - 1];
        if (direct && previous?.url?.split('#')[0] === ref.href) {
            event.preventDefault();
            history.back();
        } else if (playback) {
            put({step:'watch', path:location.pathname, playback});
        }
    });
}

function itemVisit() {
    const visit = take('watch');
    if (!visit || !document.referrer) return;
    const ref = new URL(document.referrer);
    if (ref.origin === location.origin && ref.pathname === visit.path) return visit.playback;
}

// Keep video time out of email links. Never keep a comment draft or account information.
export function rememberClipLogin(root) {
    root.addEventListener('click', event => {
        const trigger = event.target.closest('[data-clip-login]');
        const frame = trigger?.closest('[data-clip][data-current]');
        if (!frame || !sameTab(event) || trigger.target) return;
        const video = frame.querySelector('video[data-watch-player]');
        const panel = new URL(trigger.href || trigger.dataset.signIn, location.href).searchParams.get('return_clip');
        put({step:'clip-login', panel, playback:{
            clip:frame.dataset.clipId, edition:frame.dataset.clipEdition, time:video?.currentTime || 0,
            paused:!video || video.paused, origin:watchOrigin(),
        }}, 1200);
    });
}

// The return link and player share one read of the one-time handoff.
let arrival;
export function watchArrival() {
    if (arrival) return arrival;
    const id = location.pathname.match(/^\/watch\/([1-9]\d*)$/)?.[1];
    const panel = id && location.hash.match(/^#resume-(comments|report|like|follow)$/)?.[1];
    if (panel) {
        const visit = take('clip-login');
        const playback = visit?.panel === id+'-'+panel && visit.playback.clip === id ? visit.playback : null;
        arrival = {panel, playback};
    } else {
        const playback = itemVisit();
        arrival = {product:playback, playback};
    }
    return arrival;
}
