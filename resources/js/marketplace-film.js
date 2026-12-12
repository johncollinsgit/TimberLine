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
        player.focus();
        player.play().catch(() => {});
    });

    if (detail && template) {
        for (const button of detail.querySelectorAll('[data-seek]')) {
            button.hidden = false;
            button.addEventListener('click', () => {
                activate();
                const player = nativeVideo();
                const seek = () => { player.currentTime = Number(button.dataset.seek); };
                if (player.readyState) seek();
                else player.addEventListener('loadedmetadata', seek, {once: true});
                player.play().catch(() => {});
            });
        }
    }
}
