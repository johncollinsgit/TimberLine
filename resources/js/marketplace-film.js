import {attachPlayer, clock, posterControls} from './marketplace-player.js';
import {receiveNext} from './marketplace-autoplay.js';
import {storyPosition} from './marketplace-story-position.js';

let stopCurrent = null;
const signInPosition = 'mm.film.sign-in.v1';

function takeSignInPosition(detail, params) {
    if (!detail?.dataset.filmId || params.get('comments') !== detail.dataset.filmId) return null;
    try {
        const saved = JSON.parse(sessionStorage.getItem(signInPosition));
        if (saved?.id !== detail.dataset.filmId) return null;
        sessionStorage.removeItem(signInPosition);
        if (saved.revision === detail.dataset.filmRevision && saved.until > Date.now() && /^\d{1,6}$/.test(saved.at)) return saved.at;
    } catch { /* The discussion still opens without tab storage. */ }
    return null;
}

// Mobile browsers can clear the native poster before they present the first frame.
function bridgePoster(stage, cover, video) {
    const image = cover.querySelector('img');
    if (!image || video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA) return;
    const poster = image.cloneNode(false);
    poster.className = 'film-first-frame';
    poster.loading = 'eager';
    poster.alt = '';
    stage.append(poster);
    const events = new AbortController();
    const options = {once:true, signal:events.signal};
    let frame, fallback;
    const clear = () => {
        events.abort();
        clearTimeout(fallback);
        if (frame !== undefined) video.cancelVideoFrameCallback?.(frame);
        poster.remove();
    };
    video.addEventListener('error', clear, options);
    video.addEventListener('emptied', clear, options);
    // Paused returns and browsers with no frame callback still need to reveal the picture.
    video.addEventListener('loadeddata', () => {
        fallback = setTimeout(clear, 600);
    }, options);
    if (video.requestVideoFrameCallback) frame = video.requestVideoFrameCallback(clear);
    else video.addEventListener('playing', clear, options);
}

export function mountFilm(stage, recordPlay, clip = null) {
    const cover = stage.querySelector('[data-load-film]');
    const template = stage.querySelector('[data-video-template]');
    const detail = stage.closest('[data-film-detail]');
    if (!cover || !template) return;
    let video;
    if (!clip && stage.closest('[data-watch-lead]')) posterControls(stage, cover, nativeVideo);
    let counted = false;
    const bindings = clip ? new AbortController() : null;
    const params = new URL(location.href).searchParams;
    const handoff = storyPosition(detail);
    const at = handoff?.time ?? (clip ? clip.start : (params.get('t') ?? takeSignInPosition(detail, params)));

    if (!clip && detail?.dataset.filmId) {
        detail.addEventListener('click', event => {
            if (!event.target.closest('a[data-film-login]') || event.defaultPrevented
                || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const seconds = Math.floor(video?.currentTime);
            try {
                sessionStorage.removeItem(signInPosition);
                if (!Number.isInteger(seconds) || seconds <= 0) return;
                sessionStorage.setItem(signInPosition, JSON.stringify({
                    id: detail.dataset.filmId, revision: detail.dataset.filmRevision,
                    at: String(seconds), until: Date.now() + 600_000,
                }));
            } catch { /* The regular sign-in link still works. */ }
        });
    }

    function played() {
        if (!counted) {
            recordPlay();
            counted = true;
        }
    }

    function stop() {
        video?.pause();
    }

    function activate() {
        if (stopCurrent !== stop) stopCurrent?.();
        stopCurrent = stop;
    }

    function nativeVideo(visited = null, muted = false) {
        if (video) return video;
        stage.querySelector('.mm-poster')?.remove();
        video = clip?.warmed ?? template.content.firstElementChild.cloneNode(true);
        if (muted) video.defaultMuted = video.muted = true;
        // A previous click can still have media events queued after it was paused.
        video.addEventListener('play', () => { if (!video.paused) activate(); });
        video.addEventListener('playing', () => { if (!video.paused && stopCurrent === stop) played(); });
        if (detail) {
            const products = [...detail.querySelectorAll('[data-tag-start]')];
            video.addEventListener('timeupdate', () => {
                for (const product of products) {
                    const {tagStart, tagEnd} = product.dataset;
                    const active = (tagStart || tagEnd) && video.currentTime >= Number(tagStart || 0)
                        && (!tagEnd || video.currentTime < Number(tagEnd));
                    product.classList.toggle('watch-in-scene', Boolean(active));
                }
            });
        }
        video.preload = 'auto';
        stage.append(video);
        // A prepared clip already owns its range request. Restarting it here
        // makes the first frame wait for another round trip.
        if (!clip?.warmed) video.load();
        clip?.playback.apply(video);
        handoff?.track(video, bindings?.signal);
        if ((clip || handoff) && Number.isFinite(at) && at > 0) {
            video.addEventListener('loadeddata', () => {
                if (at >= video.duration) return;
                // WebKit can report a completed first seek but still be on frame zero.
                // Retry once only for the active clip's paused return position.
                video.addEventListener('seeked', () => {
                    if ((handoff || video.paused) && video.currentTime < 0.1 && at > 0.15
                        && (!clip || detail.hasAttribute('data-current'))) video.currentTime = at;
                }, {once:true, signal:bindings?.signal});
                video.currentTime = at;
            }, {once:true, signal:bindings?.signal});
        } else if (detail && /^\d{1,6}$/.test(at)) {
            const start = Number(at);
            video.addEventListener('loadeddata', () => {
                if (start <= 0 || start >= video.duration) return;
                // WebKit can acknowledge an early seek before settling on the requested frame.
                video.addEventListener('seeked', () => {
                    if (video.currentTime < start - .5) video.currentTime = start;
                }, {once:true});
                video.currentTime = start;
            }, {once:true});
        }
        cover.hidden = true;
        try {
            attachPlayer(stage, video, clip ? null : detail, visited);
            if (clip || stage.closest('[data-watch-lead]')) bridgePoster(stage, cover, video);
            if (clip) {
                const help = stage.querySelector('.mm-settings details p');
                if (help) help.textContent = 'Up and down or Page Up and Page Down change clips. Space or K plays and pauses. Left and right seek. J and L skip 10 seconds. M toggles sound. C toggles captions. F opens full screen, where up and down adjust volume. P opens picture in picture.';
            }
            return video;
        } catch {
            // Keep accessible browser controls on devices without custom player support.
            video.controls = true;
            stage.classList.remove('mm-ready');
            stage.querySelector('.mm-controls')?.remove();
        }
        video.addEventListener('error', () => {
            cover.hidden = false;
            cover.setAttribute('aria-label', 'Open original video');
            cover.querySelector('.film-play').textContent = 'Open';
            cover.dataset.fallback = 'true';
            video.hidden = true;
        });
        return video;
    }

    function play(player) {
        if (!clip) return player.play().catch(() => {});
        const current = () => stage.isConnected && detail.hasAttribute('data-current') && !document.hidden;
        if (!current() || player.hidden) return;
        clip.playback.play(player, current).then(() => {
            if (current() && player.paused) player.dispatchEvent(new Event('mm:blocked'));
        });
    }

    cover.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0 || cover.dataset.fallback) return;
        event.preventDefault();
        activate();
        const player = nativeVideo();
        if (stage.classList.contains('mm-ready')) stage.focus({preventScroll: true});
        else player.focus();
        play(player);
    });

    if (detail && template) {
        function playMoment(seconds) {
            if (!Number.isFinite(seconds) || seconds < 0) return;
            activate();
            const player = nativeVideo();
            const seek = () => { player.currentTime = Math.min(seconds, Math.max(0, player.duration - .1)); };
            if (player.readyState) seek();
            else player.addEventListener('loadedmetadata', seek, {once: true});
            play(player);
        }
        if (at && /^\d{1,6}$/.test(at)) {
            const stamp = document.createElement('small');
            stamp.className = 'mm-start';
            stamp.textContent = 'Play from '+clock(Number(at));
            cover.append(stamp);
        }
        const options = bindings ? {signal: bindings.signal} : undefined;
        detail.addEventListener('mm:seek', event => playMoment(event.detail?.seconds), options);
        if (!clip && handoff && !document.hidden && !matchMedia('(prefers-reduced-motion: reduce)').matches
            && !navigator.connection?.saveData) {
            const player = nativeVideo(null, true);
            player.play().catch(() => {
                if (player.paused) player.dispatchEvent(new Event('mm:blocked'));
            });
        }
        if (!clip && params.get('play') === 'next') {
            const url = new URL(location.href);
            const scope = detail.closest('.watch-channel')?.querySelector('[data-watch-tools]')?.dataset.scope;
            let visited;
            try { visited = receiveNext(sessionStorage, scope, url, document.referrer); }
            catch { /* Private browsing may block storage. Leave the cover available. */ }
            url.searchParams.delete('play');
            history.replaceState(history.state, '', url);
            if (visited && !document.hidden) {
                const player = nativeVideo(visited);
                player.play().catch(() => {
                    if (player.paused) player.dispatchEvent(new Event('mm:blocked'));
                });
            }
        }
        for (const button of detail.querySelectorAll('[data-seek]')) {
            button.hidden = false;
            button.addEventListener('click', () => playMoment(Number(button.dataset.seek)), options);
        }
    }
    if (!clip && stage.closest('[data-watch-lead]')) return {
        startMuted() {
            if (video || stopCurrent || document.hidden || location.hash || history.state?.watchPlace
                || performance.getEntriesByType('navigation')[0]?.type === 'back_forward'
                || matchMedia('(prefers-reduced-motion: reduce)').matches || navigator.connection?.saveData) return;
            const bounds = stage.getBoundingClientRect();
            if (bounds.top >= innerHeight || bounds.bottom <= 0) return;
            const player = nativeVideo(null, true);
            // Use the regular controls and count only a real playing event, never a rejected start.
            player.play().catch(() => {
                if (player.paused) player.dispatchEvent(new Event('mm:blocked'));
            });
            document.addEventListener('visibilitychange', () => {
                if (document.hidden && document.pictureInPictureElement !== player) player.pause();
            });
            window.addEventListener('pagehide', stop);
        },
    };
    if (clip) return {
        loadPaused: () => nativeVideo(),
        play: () => play(nativeVideo()),
        release() {
            bindings.abort();
            if (stopCurrent === stop) stopCurrent = null;
            if (!video) return;
            video.pause();
            video.removeAttribute('src');
            video.querySelectorAll('source,track').forEach(node => node.remove());
            video.load();
        },
    };
}
