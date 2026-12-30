import '../css/marketplace-story-playback.css';
import {shortsPlayback} from './marketplace-shorts-playback.js';

import {returnKey} from './marketplace-story-position.js';

const selector = 'a.post-clip[data-story-video], a.founder-welcome[data-film]';
const icons = {
    play: 'M6 4v16l13-8Z',
    pause: 'M8 5v14M16 5v14',
    muted: 'M3 9h4l5-5v16l-5-5H3ZM16 9l6 6m0-6-6 6',
    sound: 'M3 9h4l5-5v16l-5-5H3ZM16 8q4 4 0 8m3-11q7 7 0 14',
};

function paint(button, label, icon) {
    if (button.title === label) return;
    button.setAttribute('aria-label', label);
    button.title = label;
    button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + icons[icon] + '"/></svg>';
}

// One short-lived same-tab return, scoped to the original feed and edition.
// This never writes to Watch's optional viewing history or changes a shared URL.
function takeReturn(feed) {
    try {
        const saved = JSON.parse(sessionStorage.getItem(returnKey));
        sessionStorage.removeItem(returnKey);
        if (saved?.scope && saved.scope === feed.dataset.feedScope && location.hash === '#' + saved.card
            && saved.until > Date.now() && Number.isFinite(saved.time)) return saved;
    } catch { /* Native Back can still restore the page. */ }
}

export function mountStoryPlayback(feed, recordPlay) {
    if (!window.IntersectionObserver) return;
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const playback = shortsPlayback();
    const saved = takeReturn(feed);
    const registered = new WeakMap();
    const visible = new Set();
    let current, pending, timer, frameRequest, leaving = false;
    const enabled = () => !motion.matches && !navigator.connection?.saveData && navigator.onLine !== false;
    const covered = () => leaving || document.hidden || document.querySelector('dialog[open]')
        || Array.from(feed.querySelectorAll('details[open]')).some(panel => {
            // Keep offscreen report forms intact without blocking clips below.
            const rect = panel.getBoundingClientRect();
            return rect.bottom > 0 && rect.top < innerHeight && rect.height > 0;
        });

    // Like Watch, draw only plain cue text, above the persistent controls.
    function showCaptions(item) {
        const track = item.video?.textTracks[0];
        if (!track) return;
        if (track.mode === 'showing') track.mode = 'hidden';
        const on = track.mode !== 'disabled';
        item.captions.setAttribute('aria-pressed', String(on));
        item.cue.textContent = on ? Array.from(track.activeCues ?? [],
            cue => cue.getCueAsHTML?.().textContent ?? cue.text).join('\n') : '';
    }

    function update(item) {
        const {video, play, audio} = item;
        const paused = !video || video.paused;
        paint(play, paused ? 'Play' : 'Pause', paused ? 'play' : 'pause');
        if (!video) return;
        const muted = playback.isMuted(video);
        paint(audio, muted ? 'Turn sound on' : 'Mute', muted ? 'muted' : 'sound');
        showCaptions(item);
    }

    function pause(item) {
        item.attempt = null;
        item.video?.pause();
        update(item);
    }

    function release() {
        if (!current) return;
        const item = current;
        current = null;
        const {video} = item;
        pause(item);
        if (video.readyState) item.time = video.ended ? 0 : video.currentTime;
        item.frame.classList.remove('seen');
        item.video = null;
        video.removeAttribute('src');
        video.replaceChildren();
        video.load();
        video.remove();
    }

    function failed(item) {
        item.failed = true;
        release();
    }

    function count(item) {
        if (!item.intentional || item.counted || item.video.paused || !item.frame.classList.contains('seen') || covered()) return;
        item.counted = true;
        recordPlay(item.link);
    }

    function attach(item) {
        const video = document.createElement('video');
        item.video = video;
        video.playsInline = true;
        video.preload = 'none';
        video.defaultMuted = video.muted = true;
        video.setAttribute('aria-hidden', 'true');
        if (item.link.dataset.storyCaptions) {
            const track = document.createElement('track');
            track.kind = 'captions';
            track.label = 'English';
            track.srclang = 'en';
            track.src = item.link.dataset.storyCaptions;
            video.append(track);
            track.track.addEventListener('cuechange', () => {
                if (item.video === video) showCaptions(item);
            });
        }
        video.addEventListener('loadedmetadata', () => {
            const start = item.time;
            if (!(start > 0 && start < video.duration)) return;
            // Mobile WebKit may acknowledge a seek and still present frame zero.
            video.addEventListener('seeked', () => {
                if (item.video === video && start > .15 && video.currentTime < .1) video.currentTime = start;
            }, {once:true});
            video.currentTime = start;
        }, {once:true});
        video.addEventListener('play', () => {
            // A resumed clip can be buffering before its next playing event.
            if (video === item.video && item.attempt) update(item);
        });
        video.addEventListener('playing', () => {
            if (video !== item.video || !item.attempt || covered() || !enabled() || closest() !== item) {
                video.pause();
                schedule();
                return;
            }
            item.frame.classList.add('seen');
            update(item);
            count(item);
        });
        video.addEventListener('pause', () => {
            if (item.video === video) update(item);
        });
        video.addEventListener('ended', () => {
            if (item.video === video) stop(item);
        });
        video.addEventListener('timeupdate', () => {
            if (item.video === video && video.duration) item.progress.style.transform = 'scaleX(' + video.currentTime / video.duration + ')';
        });
        video.addEventListener('error', () => {
            if (item.video === video) failed(item);
        });
        item.link.append(video);
        video.src = item.source;
        return video;
    }

    async function start(item, intentional = false) {
        if (covered() || !enabled() || item.failed) return;
        if (current !== item) release();
        current = item;
        item.intentional ||= intentional;
        item.stopped = false;
        item.frame.classList.remove('stopped');
        const video = item.video ?? attach(item);
        playback.apply(video);
        if (item.restoreSound) {
            item.restoreSound = false;
            if (video.muted) playback.toggle(video);
        }
        const attempt = item.attempt = Symbol();
        const active = () => item.attempt === attempt && enabled() && !covered() && closest() === item;
        const resuming = item.frame.classList.contains('seen');
        const result = await playback.play(video, active);
        // A recent pause can interrupt a resume. Retry once, only for the same visible clip.
        if (result === 'interrupted' && resuming && active() && video.paused && !video.error) {
            await new Promise(resolve => requestAnimationFrame(resolve));
            if (active() && video.paused && !video.error) await playback.play(video, active);
        }
        if (active() && video.paused) {
            if (resuming && !video.error) stop(item);
            else failed(item);
        }
    }

    function stop(item) {
        item.stopped = true;
        item.frame.classList.add('stopped');
        pause(item);
    }

    // Only intersecting cards participate, even after many pages of infinite scroll.
    function closest() {
        let best, distance = Infinity;
        for (const item of visible) {
            const rect = item.target.getBoundingClientRect();
            const height = Math.min(innerHeight, rect.bottom) - Math.max(0, rect.top);
            const fraction = height / Math.min(rect.height, innerHeight);
            const center = Math.abs(rect.top + rect.height / 2 - innerHeight / 2);
            if (rect.width && rect.height && fraction >= (item === current ? .4 : .6) && center < distance) {
                best = item;
                distance = center;
            }
        }
        return best;
    }

    function choose() {
        frameRequest = null;
        const blocked = covered();
        const winner = enabled() && !blocked ? closest() : null;
        if (current && current !== winner) {
            if (blocked && enabled()) pause(current);
            else release();
        }
        const next = winner && !winner.stopped && !winner.failed && !winner.attempt ? winner : null;
        if (pending === next) return;
        clearTimeout(timer);
        pending = next;
        if (next) timer = setTimeout(() => {
            pending = null;
            if (next === closest() && !next.stopped && !next.attempt) start(next);
        }, 200);
    }

    function schedule() {
        if (!frameRequest) frameRequest = requestAnimationFrame(choose);
    }

    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            const item = registered.get(entry.target);
            if (entry.isIntersecting) visible.add(item);
            else visible.delete(item);
        }
        schedule();
    }, {threshold:[0, .4, .6, 1]});

    function register(root, retry = false) {
        for (const link of root.querySelectorAll(selector)) {
            if (registered.has(link)) {
                if (retry) registered.get(link).failed = false;
                continue;
            }
            const source = link.dataset.storyVideo || link.dataset.light || link.dataset.film;
            if (!source || new URL(source, location.href).origin !== location.origin) continue;
            const founder = link.classList.contains('founder-welcome');
            const target = founder ? link.querySelector('img') : link;
            const card = link.closest('article')?.id;
            if (!card || !target) continue;
            const frame = document.createElement('div');
            frame.className = founder ? 'feed-frame feed-welcome' : 'feed-frame';
            link.before(frame);
            frame.append(link);
            const controls = document.createElement('div');
            controls.className = 'feed-overlay';
            const button = name => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'feed-ctrl ' + name;
                controls.append(b);
                return b;
            };
            const play = button('play'), captions = button('captions'), audio = button('audio');
            captions.hidden = !link.dataset.storyCaptions;
            captions.textContent = 'CC';
            captions.setAttribute('aria-label', 'Captions');
            const cue = document.createElement('span');
            cue.className = 'feed-cue';
            const progress = document.createElement('div');
            progress.className = 'feed-progress';
            controls.append(cue, progress);
            const watch = document.createElement('a');
            watch.className = 'feed-watch';
            watch.href = link.href;
            watch.textContent = 'Open in Watch';
            controls.append(watch);
            frame.append(controls);
            const id = link.dataset.storyId ?? link.pathname;
            const edition = link.dataset.storyRevision ?? new URL(link.href).searchParams.get('story_revision');
            const item = {source, link, frame, target, play, captions, cue, audio, progress, card, id, edition};
            if (card === saved?.card && edition && edition === saved.edition && id === saved.id) {
                item.time = saved.time;
                item.restoreSound = saved.sound;
                if (saved.stopped) stop(item);
            }
            play.addEventListener('click', () => {
                if (item.video && !item.video.paused) stop(item);
                else start(item, true);
            });
            // On the social feed the picture toggles playback. Keyboard activation,
            // the linked title and unplayable posters keep their original destination.
            link.addEventListener('click', event => {
                if (!feed.closest('[data-community-stream]') || !event.detail || event.defaultPrevented ||
                    event.button || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey ||
                    !frame.classList.contains('seen') || (founder && !target.contains(event.target))) return;
                event.preventDefault();
                play.click();
            });
            audio.addEventListener('click', () => {
                if (!item.video) return;
                playback.toggle(item.video);
                item.intentional ||= !playback.isMuted(item.video);
                count(item);
                update(item);
            });
            captions.addEventListener('click', () => {
                const track = item.video?.textTracks[0];
                if (!track) return;
                track.mode = track.mode === 'disabled' ? 'hidden' : 'disabled';
                playback.remember(item.video);
                showCaptions(item);
            });
            registered.set(link, item);
            registered.set(target, item);
            observer.observe(target);
        }
    }

    feed.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey ||
            event.shiftKey || event.altKey || link.target || link.origin !== location.origin) return;
        const item = registered.get(link.closest('article')?.querySelector(selector));
        if (!item) return;
        const {card, id, edition, stopped} = item;
        try {
            sessionStorage.setItem(returnKey, JSON.stringify({
                card, id, edition, stopped, scope: feed.dataset.feedScope, until: Date.now() + 600_000,
                target: link.href === item.link.href ? link.pathname + link.search : null,
                time:item.video?.currentTime ?? item.time ?? 0, sound:!playback.isMuted(),
            }));
        } catch { /* Native Back still works. */ }
    });

    function refresh(event) {
        feed.classList.toggle('story-autoplay', enabled());
        if (enabled()) register(feed, event?.type === 'online');
        choose();
    }
    new MutationObserver(records => {
        if (enabled()) for (const record of records) {
            for (const node of record.addedNodes) if (node.nodeType === Node.ELEMENT_NODE) register(node);
        }
        schedule();
    }).observe(feed, {childList:true});
    new MutationObserver(choose).observe(document.body, {subtree:true, attributes:true, attributeFilter:['open']});
    document.addEventListener('visibilitychange', choose);
    window.addEventListener('pagehide', () => { leaving = true; choose(); });
    window.addEventListener('pageshow', event => {
        leaving = false;
        if (event.persisted) {
            const returned = takeReturn(feed);
            const card = returned && document.getElementById(returned.card);
            const item = registered.get(card?.querySelector(selector));
            if (item && item.edition && item.edition === returned.edition && item.id === returned.id) {
                release();
                item.time = returned.time;
                item.stopped = returned.stopped;
                item.frame.classList.toggle('stopped', item.stopped);
                update(item);
            }
        }
        choose();
    });
    window.addEventListener('scroll', schedule, {passive:true});
    window.addEventListener('resize', schedule);
    window.addEventListener('offline', refresh);
    window.addEventListener('online', refresh);
    motion.addEventListener('change', refresh);
    navigator.connection?.addEventListener?.('change', refresh);
    refresh();
}
