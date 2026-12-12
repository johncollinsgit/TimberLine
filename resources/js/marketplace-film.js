import {attachPlayer, clock} from './marketplace-player.js';

let stopCurrent = null;

export function mountFilm(stage, recordPlay) {
    const cover = stage.querySelector('[data-load-film]');
    const template = stage.querySelector('[data-video-template]');
    const detail = stage.closest('[data-film-detail]');
    if (!cover || !template) return;
    let video;
    let counted = false;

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

    function nativeVideo() {
        if (video) return video;
        video = template.content.firstElementChild.cloneNode(true);
        video.addEventListener('play', activate);
        video.addEventListener('playing', played);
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
        stage.append(video);
        cover.hidden = true;
        try {
            attachPlayer(stage, video, detail);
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

    cover.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0 || cover.dataset.fallback) return;
        event.preventDefault();
        activate();
        const player = nativeVideo();
        if (stage.classList.contains('mm-ready')) stage.focus({preventScroll: true});
        else player.focus();
        player.play().catch(() => {});
    });

    if (detail && template) {
        function playMoment(seconds) {
            if (!Number.isFinite(seconds) || seconds < 0) return;
            activate();
            const player = nativeVideo();
            const seek = () => { player.currentTime = Math.min(seconds, Math.max(0, player.duration - .1)); };
            if (player.readyState) seek();
            else player.addEventListener('loadedmetadata', seek, {once: true});
            player.play().catch(() => {});
        }
        const params = new URL(location.href).searchParams;
        const at = params.get('t');
        if (at && /^\d{1,6}$/.test(at)) {
            const stamp = document.createElement('small');
            stamp.className = 'mm-start';
            stamp.textContent = 'Play from '+clock(Number(at));
            cover.append(stamp);
            cover.addEventListener('click', e => {
                if (!e.defaultPrevented || !video || video.readyState) return;
                video.addEventListener('loadedmetadata', () => {
                    if (Number(at) < video.duration) video.currentTime = Number(at);
                }, {once:true});
            }, {once:true});
        }
        detail.addEventListener('mm:seek', event => playMoment(event.detail?.seconds));
        if (params.get('play') === 'next' && document.referrer && new URL(document.referrer).origin === location.origin && !document.hidden) {
            const player = nativeVideo();
            player.play().catch(() => player.pause());
        }
        for (const button of detail.querySelectorAll('[data-seek]')) {
            button.hidden = false;
            button.addEventListener('click', () => playMoment(Number(button.dataset.seek)));
        }
    }
}
