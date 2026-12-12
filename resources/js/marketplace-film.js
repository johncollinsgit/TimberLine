let stopCurrent = null;
let youtubeReady;

function youtubeAPI() {
    if (window.YT?.Player) return Promise.resolve(window.YT);
    if (!youtubeReady) {
        youtubeReady = new Promise(resolve => {
            const previous = window.onYouTubeIframeAPIReady;
            window.onYouTubeIframeAPIReady = () => {
                previous?.();
                resolve(window.YT);
            };
            const script = document.createElement('script');
            script.src = 'https://www.youtube.com/iframe_api';
            script.async = true;
            document.head.append(script);
        });
    }
    return youtubeReady;
}

export function mountFilm(stage, recordPlay) {
    const cover = stage.querySelector('[data-load-film]');
    const template = stage.querySelector('[data-video-template]');
    const detail = stage.closest('[data-film-detail]');
    const longForm = Boolean(stage.closest('.watch-long'));
    const timestamp = new URL(location.href).searchParams.get('t');
    const start = longForm && /^\d{1,6}$/.test(timestamp) ? Number(timestamp) : 0;
    let video, frame;
    let counted = false;

    if (longForm && template) {
        const poster = cover.querySelector('img');
        const fit = () => {
            if (!video?.videoWidth && poster.naturalWidth && poster.naturalHeight) {
                stage.style.setProperty('--film-ratio', String(poster.naturalWidth / poster.naturalHeight));
            }
        };
        if (poster?.complete) fit();
        else poster?.addEventListener('load', fit, {once: true});
    }

    function played() {
        if (!counted) {
            recordPlay();
            counted = true;
        }
    }

    function stop() {
        video?.pause();
        if (frame) {
            frame.remove();
            frame = null;
            cover.hidden = false;
        }
    }

    function activate() {
        if (stopCurrent !== stop) stopCurrent?.();
        stopCurrent = stop;
    }

    function nativeVideo() {
        if (video) return video;
        video = template.content.firstElementChild.cloneNode(true);
        // A previous click can still have media events queued after it was paused.
        video.addEventListener('play', () => { if (!video.paused) activate(); });
        video.addEventListener('playing', () => { if (!video.paused && stopCurrent === stop) played(); });
        if (longForm) {
            video.addEventListener('loadedmetadata', () => {
                if (video.videoWidth && video.videoHeight) {
                    stage.style.setProperty('--film-ratio', String(video.videoWidth / video.videoHeight));
                }
                if (start && start < video.duration) video.currentTime = start;
            }, {once: true});
        }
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

    function playYoutube() {
        const embed = new URL('https://www.youtube-nocookie.com/embed/' + encodeURIComponent(stage.dataset.youtubeFilm));
        embed.search = new URLSearchParams({autoplay: '1', playsinline: '1', enablejsapi: '1', origin: location.origin});
        if (start) embed.searchParams.set('start', String(start));
        const current = document.createElement('iframe');
        current.title = cover.getAttribute('aria-label');
        current.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        current.allowFullscreen = true;
        current.referrerPolicy = 'strict-origin-when-cross-origin';
        current.src = embed.href;
        frame = current;
        cover.hidden = true;
        stage.append(current);
        current.focus();
        youtubeAPI().then(YT => {
            if (frame !== current) return;
            new YT.Player(current, {events: {
                onStateChange(event) {
                    if (frame === current && event.data === YT.PlayerState.PLAYING) played();
                },
                onError() {
                    if (frame !== current) return;
                    stop();
                    cover.dataset.fallback = 'true';
                    cover.setAttribute('aria-label', 'Watch on YouTube');
                    cover.querySelector('.film-play').textContent = 'YouTube';
                    cover.focus();
                },
            }});
        });
    }

    cover.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0 || cover.dataset.fallback) return;
        event.preventDefault();
        activate();
        if (stage.dataset.youtubeFilm) playYoutube();
        else {
            const player = nativeVideo();
            player.focus();
            player.play().catch(() => {});
        }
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
