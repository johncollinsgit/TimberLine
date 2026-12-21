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

export function leavingClip(anchor, playback) {
    const item = new URL(anchor.href);
    if (item.origin === location.origin && /^\/products\/[^/]+$/.test(item.pathname)) {
        put({step:'product', path:item.pathname, playback});
    }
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
        const login = actions?.querySelector('[data-item-login]');
        if (login && playback) login.addEventListener('click', event => {
            if (sameTab(event)) put({step:'login', item, playback}, 1200);
        });
    } else if (location.hash === '#product-actions' && actions?.querySelector('[data-product-choice]')) {
        const visit = take('login');
        if (visit?.item === item) playback = visit.playback;
    }
    if (!direct && !playback) return;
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

export function returningFromItem() {
    const visit = take('watch');
    if (!visit || !document.referrer) return;
    const ref = new URL(document.referrer);
    if (ref.origin === location.origin && ref.pathname === visit.path) return visit.playback;
}
