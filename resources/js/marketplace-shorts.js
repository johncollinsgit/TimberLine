import {mountShare} from './marketplace-feed.js';
import {shortsPlayback} from './marketplace-shorts-playback.js';
import {shortsPager} from './marketplace-shorts-scroll.js';

export function mountShorts(root, recordPlay) {
    const track = root.querySelector('[data-shorts-track]');
    if (!track || root.dataset.mounted) return;
    root.dataset.mounted = 'true';

    const previous = root.querySelector('[data-short-prev]');
    const next = root.querySelector('[data-short-next]');
    const more = root.querySelector('[data-shorts-page]');
    const status = root.querySelector('[data-short-status]');
    const narrow = matchMedia('(max-width: 720px) and (orientation: portrait)');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const automatic = () => !reduced.matches && !navigator.connection?.saveData;
    const players = new Map();
    const counted = new WeakSet();
    const items = [];
    const ids = new Set();
    const playback = shortsPlayback();
    let active;
    let loading;
    let resume = false;
    const timestamp = new URL(location.href).searchParams.get('t');
    let firstMoment = /^\d{1,6}$/.test(timestamp) ? Number(timestamp) : undefined;
    const hasNextPage = () => more.hasAttribute('href');
    const sound = item => item.querySelector('[data-short-sound]');

    function syncSound(item) {
        const button = sound(item);
        if (!button) return;
        const muted = playback.isMuted(players.get(item)?.video);
        button.hidden = false;
        button.setAttribute('aria-pressed', String(!muted));
        button.title = muted ? 'Turn sound on' : 'Mute sound';
    }

    function playerFor(item) {
        if (players.has(item)) return players.get(item).video;
        const stage = item.querySelector('[data-short-stage]');
        const template = stage.querySelector('[data-video-template]');
        if (!template) return null; // Provider films always open at their source.
        const video = template.content.firstElementChild.cloneNode(true);
        const cover = stage.querySelector('[data-load-film]');
        const products = item.querySelectorAll('[data-tag-start]');
        players.set(item, {video, stage, original: stage.cloneNode(true)});
        video.addEventListener('play', () => {
            if (item !== active || document.hidden) video.pause();
        });
        video.addEventListener('playing', () => {
            if (item !== active || document.hidden || video.paused || counted.has(item)) return;
            counted.add(item);
            recordPlay(stage.dataset.playUrl);
        });
        video.addEventListener('volumechange', () => {
            if (item !== active || players.get(item)?.video !== video) return;
            playback.rememberSound(video);
            syncSound(item);
        });
        video.addEventListener('loadedmetadata', () => {
            if (video.videoWidth && video.videoHeight) {
                stage.style.setProperty('--short-ratio', String(video.videoWidth / video.videoHeight));
            }
        });
        video.addEventListener('timeupdate', () => {
            for (const product of products) {
                const {tagStart, tagEnd} = product.dataset;
                const visible = (tagStart || tagEnd) && video.currentTime >= Number(tagStart || 0)
                    && (!tagEnd || video.currentTime < Number(tagEnd));
                product.classList.toggle('watch-in-scene', Boolean(visible));
            }
        });
        stage.append(video);
        cover.hidden = true;
        video.controls = true;
        playback.apply(video);
        video.addEventListener('error', () => {
            video.hidden = true;
            cover.hidden = false;
            cover.dataset.fallback = 'true';
            cover.setAttribute('aria-label', 'Open original video');
            cover.querySelector('.film-play').textContent = 'Open';
        });
        return video;
    }

    function play(item, at) {
        if (document.hidden || active !== item) return;
        const video = playerFor(item);
        if (!video || video.hidden) return;
        if (item === items[0]) {
            at ??= firstMoment;
            firstMoment = undefined;
        }
        if (Number.isFinite(at) && at >= 0) {
            const seek = () => { if (at < video.duration) video.currentTime = at; };
            if (video.readyState) seek();
            else video.addEventListener('loadedmetadata', seek, {once: true});
        }
        playback.play(video, () => active === item && !document.hidden && players.get(item)?.video === video)
            .then(() => { if (item === active) syncSound(item); });
    }

    function toggleSound(item) {
        if (item !== active) return;
        const video = playerFor(item);
        if (!video || video.hidden) return;
        playback.toggle(video);
        syncSound(item);
        if (!video.muted && video.paused) play(item);
    }

    function setDetails(item, expanded) {
        const button = item.querySelector('[data-short-expand]');
        button.hidden = !narrow.matches;
        button.setAttribute('aria-expanded', String(expanded));
        item.querySelector('[data-short-details]').hidden = narrow.matches && !expanded;
    }

    function updateNavigation() {
        const index = items.indexOf(active);
        previous.disabled = index <= 0;
        next.disabled = index < 0 || (index === items.length - 1 && !hasNextPage());
    }

    function activate(item) {
        if (active === item) return;
        const prior = active;
        active = item;
        if (prior) {
            const priorPlayer = players.get(prior)?.video;
            if (priorPlayer) playback.remember(priorPlayer);
            priorPlayer?.pause();
            if (prior.contains(document.activeElement)) track.focus({preventScroll: true});
            prior.removeAttribute('data-short-active');
            setDetails(prior, false);
        }
        updateNavigation();
        if (!item) return;
        item.setAttribute('data-short-active', '');
        if (players.has(item)) playback.apply(players.get(item).video);
        syncSound(item);
        const index = items.indexOf(item);
        // Release decoders and network requests outside the current three-card window.
        for (const [card, player] of players) {
            if (Math.abs(items.indexOf(card) - index) <= 1) continue;
            player.stage.replaceWith(player.original);
            player.video.removeAttribute('src');
            player.video.querySelectorAll('source,track').forEach(node => node.remove());
            player.video.load();
            players.delete(card);
        }
        if (automatic()) play(item);
        if (index >= items.length - 2 && hasNextPage() && !navigator.connection?.saveData) loadPage();
    }

    // Use the viewport as root so scrolling to the site footer also stops playback.
    const observer = new IntersectionObserver(entries => {
        // One fast swipe can queue both an entrance and exit for the same item.
        const latest = new Map(entries.map(entry => [entry.target, entry]));
        const selected = [...latest.values()].reverse().find(entry => entry.intersectionRatio >= .55);
        if (selected) activate(selected.target);
        else if (latest.get(active)?.intersectionRatio < .4) activate(null);
    }, {threshold: [.4, .55]});

    function register(item, appended = false) {
        ids.add(item.dataset.shortItem);
        items.push(item);
        setDetails(item, false);
        if (appended) item.querySelectorAll('[data-share-post]').forEach(mountShare);
        for (const button of item.querySelectorAll('[data-seek]')) button.hidden = false;
        observer.observe(item);
    }

    async function appendPage(url) {
        track.setAttribute('aria-busy', 'true');
        try {
            if (new URL(url).origin !== location.origin) throw new Error();
            const response = await fetch(url, {
                credentials: 'same-origin', redirect: 'error', cache: 'no-store', headers: {Accept: 'text/html'},
            });
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const stream = page.querySelector('[data-shorts-track]');
            if (!stream) throw new Error();
            const added = [];
            for (const node of stream.querySelectorAll('[data-short-item]')) {
                if (ids.has(node.dataset.shortItem)) continue;
                const item = document.importNode(node, true);
                register(item, true);
                added.push(item);
            }
            track.append(...added);
            const href = page.querySelector('[data-shorts-page]')?.getAttribute('href');
            const nextPage = href && new URL(href, url);
            if (nextPage && nextPage.origin === location.origin && nextPage.href !== url) more.href = nextPage.href;
            else more.removeAttribute('href');
            more.hidden = !hasNextPage();
            status.textContent = '';
        } catch {
            status.textContent = 'More shorts couldn’t load.';
            more.hidden = false;
        } finally {
            track.removeAttribute('aria-busy');
            updateNavigation();
        }
    }

    function loadPage() {
        if (!loading && hasNextPage()) {
            loading = appendPage(more.href).finally(() => { loading = null; });
        }
        return loading;
    }

    const step = shortsPager(track, items, reduced, loadPage, hasNextPage);

    root.addEventListener('click', event => {
        const item = event.target.closest('[data-short-item]');
        if (!item) return;
        const cover = event.target.closest('[data-load-film]');
        if (cover && !cover.dataset.fallback && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            activate(item);
            play(item);
            players.get(item)?.video.focus({preventScroll: true});
        }
        if (event.target.closest('[data-short-sound]')) toggleSound(item);
        const expand = event.target.closest('[data-short-expand]');
        if (expand) setDetails(item, expand.getAttribute('aria-expanded') !== 'true');
        const stamp = event.target.closest('[data-seek]');
        if (stamp) {
            setDetails(item, false);
            play(item, Number(stamp.dataset.seek));
        }
    });

    document.addEventListener('keydown', event => {
        if (!active || event.altKey || event.ctrlKey || event.metaKey || document.fullscreenElement) return;
        const target = event.target;
        if (target !== document.body && !root.contains(target)) return;
        if (event.key === 'Escape') {
            setDetails(active, false);
            return;
        }
        if (target.closest('input,textarea,select,[contenteditable]')) return;
        if (event.key.toLowerCase() === 'm') {
            event.preventDefault();
            event.stopPropagation();
            if (!event.repeat) toggleSound(active);
            return;
        }
        if (event.shiftKey || target.closest('[data-short-details]')) return;
        if (['ArrowUp', 'PageUp', 'ArrowDown', 'PageDown'].includes(event.key)) {
            event.preventDefault();
            event.stopPropagation();
            step(event.key.endsWith('Up') ? -1 : 1);
        }
    }, true);
    function suspend() {
        const video = players.get(active)?.video;
        if (video && !video.paused) {
            resume = true;
            video.pause();
        }
    }
    function restore() {
        if (active && resume) play(active);
        resume = false;
    }
    document.addEventListener('visibilitychange', () => document.hidden ? suspend() : restore());
    window.addEventListener('pagehide', suspend);
    window.addEventListener('pageshow', restore);
    narrow.addEventListener('change', () => items.forEach(item => setDetails(item, false)));
    previous.addEventListener('click', () => step(-1));
    next.addEventListener('click', () => step(1));
    more.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        loadPage();
    });
    root.querySelector('[data-short-navigation]').hidden = false;
    const measure = () => {
        root.style.setProperty('--short-header', Math.ceil(window.scrollY + track.getBoundingClientRect().top) + 'px');
    };
    measure();
    const resize = new ResizeObserver(measure);
    resize.observe(root.querySelector('.shorts-bar'));
    const masthead = document.querySelector('.market-masthead');
    if (masthead) resize.observe(masthead);
    for (const item of track.querySelectorAll('[data-short-item]')) register(item);
}
