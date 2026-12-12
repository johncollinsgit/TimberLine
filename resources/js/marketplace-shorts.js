import {mountShare} from './marketplace-feed.js';
import {shareWatchLink} from './marketplace-share.js';
import {attachPlayer} from './marketplace-player.js';
import {mountTranscript} from './marketplace-transcript.js';
import {shortsPager} from './marketplace-shorts-scroll.js';

export function mountShorts(root, recordPlay) {
    const track = root.querySelector('[data-shorts-track]');
    if (!track || root.dataset.mounted) return;
    root.dataset.mounted = 'true';

    const previous = root.querySelector('[data-short-prev]');
    const next = root.querySelector('[data-short-next]');
    const library = root.querySelector('[data-short-library]');
    const more = root.querySelector('[data-shorts-page]');
    const status = root.querySelector('[data-short-status]');
    const narrow = matchMedia('(max-width: 720px) and (orientation: portrait)');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const automatic = () => !reduced.matches && !navigator.connection?.saveData;
    const players = new Map();
    const counted = new WeakSet();
    const items = [];
    const ids = new Set();
    let active;
    let muted = true;
    let showCaptions;
    let loading;
    let resume = false;
    const timestamp = new URL(location.href).searchParams.get('t');
    let firstMoment = /^\d{1,6}$/.test(timestamp) ? Number(timestamp) : undefined;
    const hasNextPage = () => more.hasAttribute('href');
    const sound = item => item.querySelector('[data-short-sound]');

    function syncSound(item) {
        const button = sound(item);
        if (!button) return;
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
        video.muted = muted;
        video.addEventListener('play', () => {
            if (item !== active || document.hidden) video.pause();
        });
        video.addEventListener('playing', () => {
            if (item !== active || document.hidden || video.paused || counted.has(item)) return;
            counted.add(item);
            recordPlay(stage.dataset.playUrl);
        });
        video.addEventListener('volumechange', () => {
            if (item !== active) return;
            muted = video.muted || video.volume === 0;
            syncSound(item);
        });
        const updateRatio = () => {
            if (video.videoWidth && video.videoHeight) {
                stage.style.setProperty('--short-ratio', String(video.videoWidth / video.videoHeight));
            }
        };
        video.addEventListener('loadedmetadata', updateRatio);
        video.addEventListener('resize', updateRatio);
        video.addEventListener('timeupdate', () => {
            for (const product of products) {
                const {tagStart, tagEnd} = product.dataset;
                const visible = (tagStart || tagEnd) && video.currentTime >= Number(tagStart || 0)
                    && (!tagEnd || video.currentTime < Number(tagEnd));
                product.classList.toggle('watch-in-scene', Boolean(visible));
            }
        });
        video.preload = 'auto';
        stage.append(video);
        video.load();
        cover.hidden = true;
        try {
            // The feed owns navigation. Keep the shared quality, caption and seek controls.
            attachPlayer(stage, video, null);
            const help = stage.querySelector('.mm-settings details p');
            if (help) {
                help.textContent = 'Up and down or Page Up and Page Down change shorts. M toggles sound. '
                    + 'With the player focused, Space or K plays and pauses. Left and right seek. J and L skip 10 seconds. '
                    + '0–9 jumps through the video. C toggles captions. F opens full screen, where up and down adjust volume. '
                    + 'P opens picture in picture. Shift + < or > changes speed. Comma and period step while paused.';
            }
        } catch {
            video.controls = true;
            stage.classList.remove('mm-ready');
            stage.querySelector('.mm-controls')?.remove();
            video.addEventListener('error', () => {
                video.hidden = true;
                cover.hidden = false;
                cover.dataset.fallback = 'true';
                cover.setAttribute('aria-label', 'Open original video');
                cover.querySelector('.film-play').textContent = 'Open';
            });
        }
        return video;
    }

    function play(item, at) {
        if (document.hidden || active !== item) return;
        const video = playerFor(item);
        if (!video || video.hidden) return;
        video.muted = muted;
        // Follow the browser's preference until the viewer changes captions.
        // Keep that choice across swipes, including when returning to a clip.
        const captions = video.textTracks[0];
        if (captions && showCaptions !== undefined && (captions.mode !== 'disabled') !== showCaptions) {
            captions.mode = showCaptions ? 'showing' : 'disabled';
        }
        if (item === items[0]) {
            at ??= firstMoment;
            firstMoment = undefined;
        }
        if (Number.isFinite(at) && at >= 0) {
            const seek = () => { if (at < video.duration) video.currentTime = at; };
            if (video.readyState) seek();
            else video.addEventListener('loadedmetadata', seek, {once: true});
        }
        video.play().catch(error => {
            // A swipe is not always permission to play the next film with sound.
            if (error.name !== 'NotAllowedError' || item !== active || video.muted) return;
            video.muted = true;
            video.play().catch(() => {});
        });
    }

    function toggleSound(item) {
        if (item !== active) return;
        const video = playerFor(item);
        if (!video || video.hidden) return;
        muted = !muted;
        if (!muted && video.volume === 0) video.volume = 1;
        video.muted = muted;
        syncSound(item);
        if (!muted && video.paused) play(item);
    }

    function setDetails(item, expanded) {
        const button = item.querySelector('[data-short-expand]');
        button.hidden = !narrow.matches;
        button.setAttribute('aria-expanded', String(expanded));
        item.querySelector('[data-short-details]').hidden = narrow.matches && !expanded;
    }

    async function shareVideo(item, button) {
        const {title, shareUrl: url} = button.dataset;
        const result = await shareWatchLink(title, url);
        if (result === 'copied') {
            const notice = item.querySelector('.short-share-status');
            notice.textContent = 'Link copied';
            setTimeout(() => { notice.textContent = ''; }, 2200);
        } else if (result === 'blocked') {
            setDetails(item, true);
            const group = item.querySelector('[data-share-post]');
            group.open = true;
            const link = group.querySelector('input');
            link.focus();
            link.select();
            group.querySelector('[role="status"]').textContent = 'Select and copy this link';
        }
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
            if (priorPlayer?.textTracks.length) showCaptions = priorPlayer.textTracks[0].mode !== 'disabled';
            priorPlayer?.pause();
            if (prior.contains(document.activeElement)) track.focus({preventScroll: true});
            prior.removeAttribute('data-short-active');
            setDetails(prior, false);
        }
        updateNavigation();
        if (!item) return;
        item.setAttribute('data-short-active', '');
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
        const selected = entries.find(entry => entry.intersectionRatio >= .55);
        if (selected) activate(selected.target);
        else if (entries.some(entry => entry.target === active && entry.intersectionRatio < .4)) activate(null);
    }, {threshold: [.4, .55]});

    function register(item, appended = false) {
        ids.add(item.dataset.shortItem);
        items.push(item);
        setDetails(item, item.hasAttribute('data-short-comments-open'));
        const share = item.querySelector('[data-short-share]');
        if (share) share.hidden = false;
        mountTranscript(item);
        if (appended) mountShare(item.querySelector('[data-share-post]'));
        for (const button of item.querySelectorAll('[data-seek]')) button.hidden = false;
        item.addEventListener('mm:seek', event => {
            setDetails(item, false);
            play(item, event.detail?.seconds);
        });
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
            root.dispatchEvent(new CustomEvent('mm:watch-cards', {detail: {items: added}}));
            const href = page.querySelector('[data-shorts-page]')?.getAttribute('href');
            if (href && href !== url) more.href = href;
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
            const player = players.get(item);
            const target = player.stage.classList.contains('mm-ready') ? player.stage : player.video;
            target.focus({preventScroll: true});
        }
        if (event.target.closest('[data-short-sound]')) toggleSound(item);
        const share = event.target.closest('[data-short-share]');
        if (share) shareVideo(item, share);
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
            library.open = false;
            setDetails(active, false);
            return;
        }
        if (library.open || target.closest('input,textarea,select,[contenteditable]')) return;
        if (event.key.toLowerCase() === 'm') {
            // Capture before the shared player's own shortcut to avoid muting twice.
            event.preventDefault();
            event.stopPropagation();
            if (!event.repeat) toggleSound(active);
            return;
        }
        if (event.shiftKey || target.closest('.mm-settings,[data-short-details]')) return;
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
    document.addEventListener('click', event => {
        if (!library.contains(event.target)) library.open = false;
    });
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
