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

export const validWatchOrigin = path => typeof path === 'string' && (
    /^\/(?:stories|watch(?:\/[1-9]\d*)?|community\/(?:posts|network\/circles)\/[1-9]\d*)(?:[?#]|$)/.test(path)
    || /^\/(?:\?[^#]*)?#home-(?:clip|feature|thread)-[1-9]\d*$/.test(path)
);

// Only retain public feed filters and the card's position across the account step.
function watchOrigin() {
    const origin = history.state?.watchOrigin;
    if (!validWatchOrigin(origin?.path)) return;
    const url = new URL(origin.path, location.href);
    for (const name of [...url.searchParams.keys()]) {
        if (!['posts','after','page','format','theme','playlist','maker','q','feed','tab','sort','find'].includes(name)) url.searchParams.delete(name);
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

// A product question can involve a follow, a price review and the actual send.
// Carry only the public clip and product through those same-tab navigations.
const makerRoom = url => url?.origin === location.origin &&
    url.pathname.match(/^\/account\/makers\/([1-9]\d*)\/messages$/)?.[1];

function rememberQuestion(playback) {
    function leave(url) {
        const maker = makerRoom(url);
        if (maker) put({step:'question', maker, product:location.pathname, playback});
    }
    // A change of finish replaces the full product, including its question form.
    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.target || !form.elements.namedItem('product')) return;
        // The Follow button is named "action" and shadows form.action.
        leave(new URL(form.getAttribute('action'),location.href));
    });
    document.addEventListener('click', event => {
        const anchor = event.target.closest('a[href]');
        if (!anchor || anchor.target || !sameTab(event)) return;
        const url = new URL(anchor.href);
        if (url.searchParams.has('product')) leave(url);
    });
}

function questionProduct(ref) {
    const maker = makerRoom(ref);
    if (!maker) return;
    const visit = take('question-product');
    if (visit?.maker === maker && visit.product === location.pathname) return visit.playback;
}

export function questionReturn(link) {
    const maker = makerRoom(location);
    const ref = document.referrer && new URL(document.referrer);
    if (!maker || ref?.origin !== location.origin) return;
    const room = link.closest('.chat-room');
    const draft = room.querySelector('form.mm-ask-item');
    const questionItem = draft?.querySelector('.mm-thread-item')?.pathname;
    let visit = take('question');
    // A shopper may submit from the server-rendered product before its module loads.
    if (!visit && questionItem === ref.pathname) {
        const pending = take('product');
        if (pending?.path === questionItem) {
            visit = {step:'question', maker, product:questionItem, playback:pending.playback};
        }
    }
    if (maker !== visit?.maker) return;
    const {product, playback, submitted} = visit;
    if (submitted ? ref.pathname !== location.pathname : ref.pathname !== product) return;
    if (!submitted && questionItem !== product) return;

    link.href = '/watch/' + playback.clip;
    link.hidden = false;
    link.addEventListener('click', event => {
        if (sameTab(event)) put({step:'watch', path:location.pathname, playback});
    });
    draft?.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const source = [playback.clip, playback.edition, playback.tag].join(':');
        const field = draft.elements.namedItem('clip_source');
        if (field && /^[1-9]\d*:\d+:[1-9]\d*$/.test(source)) {
            field.value = source;
        }
        put({...visit, submitted:true});
    });
    room.addEventListener('click', event => {
        const anchor = event.target.closest('a[href]');
        if (!anchor || anchor.target || !sameTab(event)) return;
        const url = new URL(anchor.href);
        if (url.origin === location.origin && url.pathname === product) {
            put({step:'question-product', maker, product, playback});
        }
    });
}

export function productReturn(link) {
    const actions = document.getElementById('product-actions');
    const item = actions?.dataset.item;
    const ref = document.referrer && new URL(document.referrer);
    const direct = ref && ref.origin === location.origin && (
        /^\/watch\/(?:clips|[1-9]\d*)$/.test(ref.pathname)
        || (ref.pathname === '/watch' && ref.searchParams.get('format') === 'short' && !ref.searchParams.has('q'))
    );
    let playback = questionProduct(ref);
    if (direct) {
        const visit = take('product');
        if (visit?.path === location.pathname) playback = visit.playback;
    } else if (location.hash === '#product-actions' && actions?.querySelector('[data-product-choice]')) {
        const visit = take('login');
        if (visit?.item === item) playback = visit.playback;
    }
    if (!direct && !playback) return;
    link.hidden = false;
    link.textContent = 'Back to video';
    link.classList.add('button', 'compact', 'secondary');
    const destination = direct ? new URL(ref) : new URL('/watch/' + playback.clip, location.href);
    if (direct && playback && destination.pathname !== '/watch/' + playback.clip) {
        // A fresh feed can lead with a newer clip. The fallback needs an exact clip.
        destination.pathname = '/watch/' + playback.clip;
        destination.hash = '';
        for (const name of [...destination.searchParams.keys()]) {
            if (!['maker', 'playlist', 'theme'].includes(name)) destination.searchParams.delete(name);
        }
    }
    link.href = destination.href;
    if (playback) {
        rememberQuestion(playback);
        // A changed store option or an expired session can replace the login link.
        document.addEventListener('click', event => {
            if (!sameTab(event)) return;
            const login = event.target.closest('#product-actions [data-item-login]');
            const current = login?.closest('#product-actions').dataset.item;
            if (current) put({step:'login', item:current, playback}, 1200);
        });
    }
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
        const product = trigger.closest('[data-clip-product]');
        const panel = new URL(trigger.href || trigger.dataset.signIn, location.href).searchParams.get('return_clip');
        put({step:'clip-login', panel, playback:{
            clip:frame.dataset.clipId, edition:frame.dataset.clipEdition, time:video?.currentTime || 0,
            paused:!video || video.paused, origin:watchOrigin(),
            tag:product?.id.match(/^watch-product-([1-9]\d*)$/)?.[1],
            resume:Boolean(trigger.closest('[data-resume-tag]')),
        }}, 1200);
    });
}

// The return link and player share one read of the one-time handoff.
let arrival;
export function watchArrival() {
    if (arrival) return arrival;
    const id = location.pathname.match(/^\/watch\/([1-9]\d*)$/)?.[1];
    const panel = id && location.hash.match(/^#resume-(comments|report|like|follow|shop)$/)?.[1];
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
